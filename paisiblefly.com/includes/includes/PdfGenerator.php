<?php
/**
 * Générateur PDF — Accusé de réception Paisible Fly (TCPDF)
 * Disposition identique à la maquette (en-tête 2 blocs + pied de page)
 */

require_once dirname(__DIR__) . '/vendor/tecnickcom/tcpdf/tcpdf.php';

class PdfGenerator
{
    private $config;
    private $assetsDir;
    /** @var string[] */
    private $tempFiles = [];

    public function __construct($config)
    {
        $this->config = $config;
        $this->assetsDir = $config['paths']['assets'];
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

        $safeName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $data['nom_complet']);
        $filename = "accuse_{$dossierNumber}_{$safeName}.pdf";
        $outputPath = $generatedDir . '/' . $filename;

        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('Paisible Fly Agency');
        $pdf->SetAuthor('Paisible Fly Agency');
        $pdf->SetTitle('Accusé de Réception - ' . $data['nom_complet']);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(10, 8, 10);
        $pdf->SetAutoPageBreak(false);
        $pdf->AddPage();

        $submittedAt = new DateTime('now', new DateTimeZone('Africa/Kinshasa'));

        $this->renderHeader($pdf);
        $this->renderCandidateSection($pdf, $data, $photoPath, $dossierNumber);
        $this->renderBody($pdf);
        $this->renderQrCode($pdf);
        $this->renderPartnersAndDate($pdf, $submittedAt);
        $this->renderAgencyBlock($pdf);
        $this->renderBottomBar($pdf);

        // Barre rouge verticale droite (maquette)
        $pdf->SetDrawColor(200, 16, 46);
        $pdf->SetLineWidth(2.0);
        $pdf->Line(204, 52, 204, 258);

        $pdf->Output($outputPath, 'F');

        /* Sidecar JSON : lecture fiable pour le tableau de bord (sans OCR) */
        $this->writeDossierMeta($generatedDir, $dossierNumber, $data, $submittedAt, $filename);

        return $outputPath;
    }

    /**
     * Enregistre meta_B-XXX-XXX.json à côté du PDF d'accusé.
     */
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
        ];
        $path = rtrim($generatedDir, '/\\') . '/meta_' . $safe . '.json';
        @file_put_contents(
            $path,
            json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
    }

    private function resolveImage($localName, $remoteUrl = null)
    {
        $local = $this->assetsDir . '/' . $localName;
        $candidates = [];

        if (is_file($local)) {
            $candidates[] = $local;
        }

        if ($remoteUrl) {
            $remoteCache = $this->assetsDir . '/.cache_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $localName);
            if (!is_file($remoteCache) || (time() - filemtime($remoteCache)) > 86400) {
                $ctx = stream_context_create([
                    'http' => [
                        'timeout' => 15,
                        'header'  => "User-Agent: PaisibleFlyPDF/1.0\r\nAccept: image/*,*/*\r\n",
                    ],
                    'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
                ]);
                $bin = @file_get_contents($remoteUrl, false, $ctx);
                if ($bin !== false && strlen($bin) > 100) {
                    @file_put_contents($remoteCache, $bin);
                }
            }
            if (is_file($remoteCache) && filesize($remoteCache) > 100) {
                $candidates[] = $remoteCache;
            }
        }

        foreach ($candidates as $path) {
            $ready = $this->ensureJpegOrPng($path);
            if ($ready) {
                return $ready;
            }
        }
        return null;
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
        if (strncmp($raw, 'GIF8', 4) === 0) {
            $img = @imagecreatefromstring($raw);
            if (!$img) {
                return null;
            }
            $tmp = sys_get_temp_dir() . '/pf_pdf_' . bin2hex(random_bytes(6)) . '.png';
            imagepng($img, $tmp);
            imagedestroy($img);
            $this->tempFiles[] = $tmp;
            return $tmp;
        }
        if (strncmp($raw, 'RIFF', 4) === 0 && substr($raw, 8, 4) === 'WEBP') {
            $img = @imagecreatefromstring($raw);
            if (!$img && function_exists('imagecreatefromwebp')) {
                $img = @imagecreatefromwebp($path);
            }
            if (!$img) {
                return null;
            }
            $tmp = sys_get_temp_dir() . '/pf_pdf_' . bin2hex(random_bytes(6)) . '.jpg';
            imagejpeg($img, $tmp, 90);
            imagedestroy($img);
            $this->tempFiles[] = $tmp;
            return $tmp;
        }
        return null;
    }

    private function cropCoverImage($srcPath, $targetWmm, $targetHmm, $dpi = 150)
    {
        if (!$srcPath || !is_file($srcPath) || !function_exists('imagecreatetruecolor')) {
            return null;
        }
        $info = @getimagesize($srcPath);
        if (!$info) {
            return null;
        }
        $srcW = (int) $info[0];
        $srcH = (int) $info[1];
        if ($srcW < 2 || $srcH < 2) {
            return null;
        }

        $mime = $info['mime'] ?? '';
        if ($mime === 'image/jpeg') {
            $src = @imagecreatefromjpeg($srcPath);
        } elseif ($mime === 'image/png') {
            $src = @imagecreatefrompng($srcPath);
        } else {
            $src = @imagecreatefromstring((string) file_get_contents($srcPath));
        }
        if (!$src) {
            return null;
        }

        $dstW = max(1, (int) round($targetWmm * $dpi / 25.4));
        $dstH = max(1, (int) round($targetHmm * $dpi / 25.4));
        $srcRatio = $srcW / $srcH;
        $dstRatio = $dstW / $dstH;

        if ($srcRatio > $dstRatio) {
            $cropH = $srcH;
            $cropW = (int) round($srcH * $dstRatio);
            $srcX = (int) round(($srcW - $cropW) / 2);
            $srcY = 0;
        } else {
            $cropW = $srcW;
            $cropH = (int) round($srcW / $dstRatio);
            $srcX = 0;
            $srcY = (int) round(($srcH - $cropH) / 2);
        }

        $dst = imagecreatetruecolor($dstW, $dstH);
        imagecopyresampled($dst, $src, 0, 0, $srcX, $srcY, $dstW, $dstH, $cropW, $cropH);
        imagedestroy($src);

        $tmp = sys_get_temp_dir() . '/pf_cover_' . bin2hex(random_bytes(6)) . '.jpg';
        imagejpeg($dst, $tmp, 92);
        imagedestroy($dst);
        $this->tempFiles[] = $tmp;
        return $tmp;
    }

    private function placeCoverImage($pdf, $srcPath, $x, $y, $w, $h)
    {
        $covered = $this->cropCoverImage($srcPath, $w, $h);
        $path = $covered ?: $srcPath;
        $pdf->Image($path, $x, $y, $w, $h, '', '', '', false, 300, '', false, false, 0, false);
    }

    /**
     * En-tête : bandeau unique (sans logo.png / sans entete-pdf2.jpg).
     */
    private function renderHeader($pdf)
    {
        $x = 10;
        $y = 7;
        $totalW = 190;
        $h = 42;

        $banner = $this->resolveImage('entete-pdf1.jpg', 'https://paisiblefly.com/entete-pdf1.jpg')
            ?: $this->resolveImage('entete.jpg', 'https://paisiblefly.com/entete.jpg');
        if ($banner) {
            $this->placeCoverImage($pdf, $banner, $x, $y, $totalW, $h);
        } else {
            $pdf->SetFillColor(180, 40, 40);
            $pdf->Rect($x, $y, $totalW, $h, 'F');
        }

        $pdf->SetAlpha(0.30);
        $pdf->SetFillColor(170, 20, 30);
        $pdf->Rect($x, $y, $totalW, $h, 'F');
        $pdf->SetAlpha(1);

        // Coins bas arrondis
        $pdf->SetFillColor(255, 255, 255);
        $pdf->Circle($x, $y + $h, 5, 180, 270, 'F');
        $pdf->Circle($x + $totalW, $y + $h, 5, 0, 90, 'F');

        $pdf->SetFont('helvetica', 'B', 22);
        $titleY = $y + 12;
        $pdf->SetTextColor(200, 16, 46);
        $pdf->SetXY($x + 8, $titleY);
        $pdf->Cell(85, 9, 'BOURSES', 0, 0, 'R');
        $pdf->SetTextColor(0, 70, 160);
        $pdf->Cell(90, 9, ' ETUDES', 0, 1, 'L');

        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->SetXY($x + 8, $titleY + 11);
        $pdf->Cell(174, 6, 'VOTRE AVENIR COMMENCE ICI', 0, 1, 'C');
        $pdf->SetTextColor(0, 0, 0);
    }

    private function renderCandidateSection($pdf, $data, $photoPath, $dossierNumber)
    {
        $y = 52;
        $pdf->SetFillColor(200, 16, 46);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->SetXY(10, $y);
        $pdf->Cell(190, 7, '  Informations du candidat(e)', 0, 1, 'L', true);

        $y += 10;
        $pdf->SetTextColor(40, 40, 40);
        $pct = isset($data['pourcentage']) ? (string) $data['pourcentage'] : '';
        if ($pct !== '' && strpos($pct, '%') === false) {
            $pct .= ' %';
        }
        $fields = [
            'Nom Complet'      => $data['nom_complet'] ?? '',
            'Mail'             => $data['email'] ?? '',
            'Programme'        => $data['programme'] ?? '',
            'Filière'          => (!empty($data['filiere']) && $data['filiere'] !== 'N/A')
                ? $data['filiere']
                : '—',
            'Pourcentages (%)' => $pct !== '' ? $pct : '—',
            'N° Dossier'       => $dossierNumber,
        ];
        foreach ($fields as $label => $value) {
            $pdf->SetXY(14, $y);
            $pdf->SetFont('helvetica', 'B', 8.5);
            $pdf->Cell(42, 5.8, $label, 0, 0);
            $pdf->SetFont('helvetica', 'B', 8.5);
            $pdf->Cell(4, 5.8, ':', 0, 0);
            $pdf->SetFont('helvetica', '', 8.5);
            $pdf->SetFillColor(235, 235, 235);
            $pdf->Cell(84, 5.8, '  ' . $value, 0, 1, 'L', true);
            $y += 6.6;
        }

        $photoX = 152;
        $photoY = 62;
        $pdf->SetDrawColor(0, 0, 0);
        $pdf->SetLineWidth(0.5);
        $pdf->Rect($photoX, $photoY, 40, 48);

        $photoReady = $photoPath ? $this->ensureJpegOrPng($photoPath) : null;
        if ($photoReady) {
            $pdf->Image($photoReady, $photoX + 1, $photoY + 1, 38, 40);
        } else {
            $pdf->SetFont('helvetica', 'B', 10);
            $pdf->SetXY($photoX, $photoY + 18);
            $pdf->Cell(40, 6, 'PHOTO', 0, 0, 'C');
        }
        $pdf->SetDrawColor(200, 16, 46);
        $pdf->SetLineWidth(1.5);
        $pdf->Line($photoX, $photoY + 48, $photoX + 40, $photoY + 48);
        $pdf->SetTextColor(0, 0, 0);
    }

    private function renderBody($pdf)
    {
        $pdf->SetY(116);
        $pdf->SetFont('helvetica', 'BU', 14);
        $pdf->Cell(0, 9, 'Accusé de Réception', 0, 1, 'C');

        $pdf->SetFont('helvetica', '', 9);
        $text = "Nous accusons réception de votre candidature pour une bourse d'études en France auprès de l'agence Paisible Fly Agency. "
            . "Nous vous assurons que notre équipe, en collaboration avec nos partenaires spécialisés dans le domaine de l'éducation et de la formation professionnelle, "
            . "est déjà en train de traiter votre dossier.\n\n"
            . "Votre demande sera traitée dans un délai de 3 à 5 jours. "
            . "Nous vous invitons à scanner le code QR ci-dessous d'ici trois jours pour suivre l'évolution de votre dossier.";
        $pdf->SetXY(18, 128);
        $pdf->MultiCell(174, 5, $text, 0, 'C');
    }

    private function renderQrCode($pdf)
    {
        $url = $this->config['verification_url'];
        $y = 158;
        $localQr = $this->assetsDir . '/QR_Code_Verification_Etudiant.png';
        $qr = is_file($localQr) ? ($this->ensureJpegOrPng($localQr) ?: $localQr) : null;

        if ($qr && is_file($qr)) {
            $pdf->Image($qr, 82, $y, 46, 46, '', $url);
            $pdf->Link(82, $y, 46, 46, $url);
        } else {
            $style = ['border' => 0, 'padding' => 2, 'fgcolor' => [0, 0, 0], 'bgcolor' => [255, 255, 255]];
            $pdf->write2DBarcode($url, 'QRCODE,H', 82, $y, 46, 46, $style, 'N');
            $pdf->Link(82, $y, 46, 46, $url);
        }
    }

    private function renderPartnersAndDate($pdf, DateTime $now = null)
    {
        $y = 208;

        // Même taille pour b1/b2/b3/b4, collés (aucun espace)
        $logos = [
            ['b1.jpg', 'https://paisiblefly.com/b1.jpg'],
            ['b2.jpg', 'https://paisiblefly.com/b2.jpg'],
            ['b33.jpg', 'https://paisiblefly.com/b33.jpg'],
            ['b4.jpg', 'https://paisiblefly.com/b4.jpg'],
        ];
        $logoW = 20;
        $logoH = 12;
        $gap = 0;
        $startX = 14;
        $i = 0;
        foreach ($logos as $pair) {
            $path = $this->resolveImage($pair[0], $pair[1]);
            if (!$path && $pair[0] === 'b33.jpg') {
                $path = $this->resolveImage('b3.jpg', 'https://paisiblefly.com/b3.jpg');
            }
            if ($path) {
                // Crop cover = même cadre pour chaque logo (b1 inclus)
                $this->placeCoverImage(
                    $pdf,
                    $path,
                    $startX + ($i * ($logoW + $gap)),
                    $y,
                    $logoW,
                    $logoH
                );
            }
            $i++;
        }

        if (!$now instanceof DateTime) {
            $now = new DateTime('now', new DateTimeZone('Africa/Kinshasa'));
        }
        $pdf->SetFont('helvetica', '', 8);
        $pdf->SetTextColor(40, 40, 40);
        $pdf->SetXY(128, $y + 1);
        $pdf->Cell(72, 5, 'Date de soumission : ' . $now->format('d/m/Y'), 0, 1, 'R');
        $pdf->SetX(128);
        $pdf->Cell(72, 5, 'Heure : ' . $now->format('H:i'), 0, 1, 'R');
        $pdf->SetTextColor(0, 0, 0);
    }

    private function renderAgencyBlock($pdf)
    {
        $y = 224;

        // Boîte agence (gauche) — maquette
        $pdf->SetDrawColor(180, 180, 180);
        $pdf->SetLineWidth(0.4);
        $pdf->SetFillColor(236, 236, 236);
        $pdf->Rect(10, $y, 112, 34, 'DF');

        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->SetXY(14, $y + 3);
        $pdf->Cell(70, 5, 'Paisible Fly - Agency', 0, 0);

        $checkX = 86;
        $checkY = $y + 5.5;
        $pdf->SetFillColor(30, 136, 229);
        $pdf->Circle($checkX, $checkY, 3.0, 0, 360, 'F');
        $pdf->SetDrawColor(255, 255, 255);
        $pdf->SetLineWidth(0.55);
        $pdf->Line($checkX - 1.2, $checkY, $checkX - 0.3, $checkY + 1.1);
        $pdf->Line($checkX - 0.3, $checkY + 1.1, $checkX + 1.4, $checkY - 1.0);

        $pdf->SetTextColor(55, 55, 55);
        $pdf->SetFont('helvetica', '', 6.5);
        $pdf->SetXY(14, $y + 11);
        $pdf->MultiCell(104, 3.4,
            "119, Av. Lokolela, 2ème niveau Immeuble Voici l'homme / Kinshasa - RDC\n"
            . "+1 (286) 336-3628 / infos@paisiblefly.com\n"
            . "www.paisiblefly.com",
            0, 'L'
        );

        // Boîte cachet / signature (droite)
        $boxX = 126;
        $boxY = $y;
        $boxW = 74;
        $boxH = 34;
        $pdf->SetFillColor(255, 255, 255);
        $pdf->SetDrawColor(200, 200, 200);
        $pdf->Rect($boxX, $boxY, $boxW, $boxH, 'DF');

        $cs = $this->resolveImage('cs.jpg', 'https://paisiblefly.com/cs.jpg')
            ?: $this->resolveImage('cachet.jpg', null)
            ?: $this->resolveImage('cachet.png', null);
        if ($cs) {
            $pdf->Image($cs, $boxX + 2, $boxY + 1.5, $boxW - 4, $boxH - 3, '', '', '', false, 300, '', false, false, 0, true);
        }
        $pdf->SetTextColor(0, 0, 0);
    }

    /**
     * Pied de page : ligne rouge + téléphone / mail / lieu sur UNE ligne (icônes visibles).
     */
    private function renderBottomBar($pdf)
    {
        // Ligne rouge avec petit espace central (maquette)
        $pdf->SetDrawColor(200, 16, 46);
        $pdf->SetLineWidth(1.3);
        $pdf->Line(10, 261, 92, 261);
        $pdf->Line(108, 261, 200, 261);

        $y = 264;
        $items = [
            ['type' => 'phone', 'text' => '+243 84 444 4486'],
            ['type' => 'mail',  'text' => 'bourses@paisiblefly.com'],
            ['type' => 'pin',   'text' => 'Kinshasa / Dubai / Las Vegas'],
        ];

        // Largeurs texte mesurées pour coller les 3 blocs (pas d'espacement excessif)
        $pdf->SetFont('helvetica', '', 7.2);
        $iconGap = 2.0;
        $blockGap = 6.0;
        $widths = [];
        $totalW = 0;
        foreach ($items as $i => $item) {
            $tw = $pdf->GetStringWidth($item['text']);
            $bw = 6.2 + $iconGap + $tw;
            $widths[] = $bw;
            $totalW += $bw + ($i > 0 ? $blockGap : 0);
        }
        $x = 10 + max(0, (190 - $totalW) / 2);
        $cy = $y + 4.2;

        foreach ($items as $i => $item) {
            $this->drawFooterIcon($pdf, $item['type'], $x + 3.1, $cy, 3.1);
            $pdf->SetTextColor(25, 25, 25);
            $pdf->SetFont('helvetica', '', 7.2);
            $pdf->SetXY($x + 6.2 + $iconGap, $y + 2.4);
            $pdf->Cell($widths[$i] - 6.2 - $iconGap, 4, $item['text'], 0, 0, 'L');
            $x += $widths[$i] + $blockGap;
        }
        $pdf->SetTextColor(0, 0, 0);
    }

    /** Pastille noire + pictogramme blanc (toujours visible, sans Unicode). */
    private function drawFooterIcon($pdf, $type, $cx, $cy, $r)
    {
        $pdf->SetFillColor(20, 20, 20);
        $pdf->Circle($cx, $cy, $r, 0, 360, 'F');
        $pdf->SetDrawColor(255, 255, 255);
        $pdf->SetFillColor(255, 255, 255);
        $pdf->SetLineWidth(0.35);

        if ($type === 'phone') {
            // Combiné stylisé
            $pdf->SetLineWidth(0.55);
            $pdf->Line($cx - 1.1, $cy - 1.4, $cx - 1.1, $cy + 1.4);
            $pdf->Line($cx + 1.1, $cy - 1.4, $cx + 1.1, $cy + 1.4);
            $pdf->Line($cx - 1.1, $cy - 1.4, $cx + 1.1, $cy - 1.4);
            $pdf->Line($cx - 1.1, $cy + 1.4, $cx + 1.1, $cy + 1.4);
            $pdf->Circle($cx, $cy + 0.85, 0.28, 0, 360, 'F');
        } elseif ($type === 'mail') {
            // Enveloppe
            $pdf->Rect($cx - 1.5, $cy - 1.0, 3.0, 2.0, 'D');
            $pdf->Line($cx - 1.5, $cy - 1.0, $cx, $cy + 0.2);
            $pdf->Line($cx + 1.5, $cy - 1.0, $cx, $cy + 0.2);
        } else {
            // Pin localisation
            $pdf->Circle($cx, $cy - 0.55, 1.05, 0, 360, 'D');
            $pdf->Circle($cx, $cy - 0.55, 0.35, 0, 360, 'F');
            $pdf->Line($cx, $cy + 0.45, $cx, $cy + 1.55);
        }
    }
}
