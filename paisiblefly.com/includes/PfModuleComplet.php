<?php
/**
 * Mobule Complet — PDF personnalise + message profil + telechargement
 * Template : templates/module.pdf
 */

class PfModuleComplet
{
    public const TEMPLATE_NAME = 'module.pdf';
    public const DOC_FILENAME = 'module.pdf';
    public const MESSAGE_TEXT = 'Veuillez telecharger votre Mobule Complet suite a votre demarche d etudes.';

    /** @var array<string,mixed>|null */
    private static $cfgCache = null;

    public static function config(): array
    {
        if (self::$cfgCache !== null) {
            return self::$cfgCache;
        }
        $file = dirname(__DIR__) . '/config/config.php';
        $cfg = is_file($file) ? @include $file : null;
        self::$cfgCache = is_array($cfg) ? $cfg : [];
        return self::$cfgCache;
    }

    public static function rootDir(): string
    {
        $cfg = self::config();
        if (!empty($cfg['paths']['root'])) {
            return rtrim(str_replace('\\', '/', (string) $cfg['paths']['root']), '/');
        }
        return str_replace('\\', '/', dirname(__DIR__));
    }

    public static function connexionDir(): string
    {
        $cfg = self::config();
        if (!empty($cfg['paths']['connexion'])) {
            return rtrim(str_replace('\\', '/', (string) $cfg['paths']['connexion']), '/');
        }
        return self::rootDir() . '/connexion';
    }

    public static function generatedDir(): string
    {
        $cfg = self::config();
        if (!empty($cfg['paths']['generated'])) {
            return rtrim(str_replace('\\', '/', (string) $cfg['paths']['generated']), '/');
        }
        return self::rootDir() . '/generated';
    }

    public static function resolveTemplate(): ?string
    {
        $root = self::rootDir();
        $names = [
            self::TEMPLATE_NAME,
            'module.pdf',
            'Module.pdf',
            'mobule-complet.pdf',
            'Mobule-complet.pdf',
            'mobule_complet.pdf',
            'module-complet-bourse.pdf',
            'module-complet.pdf',
            'Module-complet-bourse.pdf',
        ];
        $dirs = [
            $root . '/templates',
            $root . '/Templates',
            dirname(__DIR__) . '/templates',
        ];
        foreach ($dirs as $dir) {
            foreach ($names as $name) {
                $path = $dir . '/' . $name;
                if (is_file($path) && filesize($path) > 1000) {
                    return $path;
                }
            }
            foreach (glob($dir . '/*[Mm]obule*[Cc]omplet*.pdf') ?: [] as $g) {
                if (is_file($g) && filesize($g) > 1000) {
                    return $g;
                }
            }
            foreach (glob($dir . '/*[Mm]odule*[Cc]omplet*.pdf') ?: [] as $g) {
                if (is_file($g) && filesize($g) > 1000) {
                    return $g;
                }
            }
        }
        return null;
    }

    public static function isModuleDocName(string $file): bool
    {
        $base = strtolower(basename($file));
        if ($base === self::DOC_FILENAME || $base === 'module.pdf' || $base === 'mobule-complet.pdf') {
            return true;
        }
        if (substr($base, -4) !== '.pdf') {
            return false;
        }
        $hasComplet = strpos($base, 'complet') !== false;
        $hasMobule = strpos($base, 'mobule') !== false || strpos($base, 'module') !== false;
        return $hasComplet && $hasMobule;
    }

    public static function hasAgencyMessage(string $dossier): bool
    {
        $msgFile = self::connexionDir() . '/' . strtoupper($dossier) . '/message.json';
        if (!is_file($msgFile)) {
            return false;
        }
        $msg = json_decode((string) @file_get_contents($msgFile), true);
        return is_array($msg) && trim((string) ($msg['texte'] ?? '')) !== '';
    }

    /**
     * Apres activation du bloc frais : message + PDF + notifications.
     * Le message est TOUJOURS depose, meme si la personnalisation PDF echoue.
     *
     * @return array{ok:bool,message:string,pdf?:string}
     */
    public static function deliverOnFraisActivate(string $dossier, array $meta = []): array
    {
        $dossier = strtoupper(trim($dossier));
        if (!preg_match('/^B-\d{3}-\d{3}$/', $dossier)) {
            return ['ok' => false, 'message' => 'Dossier invalide.'];
        }

        $dir = self::connexionDir() . '/' . $dossier;
        $docsDir = $dir . '/docs';
        foreach ([$dir, $docsDir] as $d) {
            if (!is_dir($d) && !@mkdir($d, 0755, true) && !is_dir($d)) {
                return ['ok' => false, 'message' => 'Impossible de creer ' . $d];
            }
        }

        $dest = $docsDir . '/' . self::DOC_FILENAME;
        $pdfNote = '';
        $pdfOk = false;

        try {
            $now = new DateTime('now', new DateTimeZone('Africa/Kinshasa'));
            $pdfPath = self::generatePersonalizedPdf($dossier, $meta, $now, false);
            if ($pdfPath && is_file($pdfPath)) {
                if (!@copy($pdfPath, $dest)) {
                    @file_put_contents($dest, (string) @file_get_contents($pdfPath));
                }
                $pdfOk = is_file($dest);
            }
        } catch (Throwable $e) {
            $pdfNote = $e->getMessage();
        }

        if (!$pdfOk) {
            $tpl = self::resolveTemplate();
            if ($tpl && is_file($tpl)) {
                if (!@copy($tpl, $dest)) {
                    @file_put_contents($dest, (string) @file_get_contents($tpl));
                }
                $pdfOk = is_file($dest);
                if ($pdfOk && $pdfNote === '') {
                    $pdfNote = 'PDF modele copie (personnalisation non appliquee).';
                }
            }
        }

        self::writeAgencyMessage($dossier, $pdfOk ? $dest : '');

        self::pushStudentNotif($dossier, [
            'id' => 'module:ready:' . date('YmdHis'),
            'type' => 'message',
            'title' => 'Mobule Complet disponible',
            'body' => self::MESSAGE_TEXT,
            'action' => 'message',
            'unread' => true,
        ]);
        self::pushAdminNotif([
            'id' => 'module:sent:' . $dossier . ':' . date('YmdHis'),
            'type' => 'module',
            'title' => 'Mobule Complet envoye',
            'body' => 'Le Mobule Complet a ete depose sur le profil de ' . $dossier
                . ($pdfOk ? '.' : ' (sans PDF — verifiez templates/module.pdf).'),
            'dossier' => $dossier,
            'unread' => true,
        ]);

        if (!$pdfOk) {
            return [
                'ok' => true,
                'message' => 'Message depose. PDF manquant : placez templates/module.pdf'
                    . ($pdfNote !== '' ? ' (' . $pdfNote . ')' : ''),
            ];
        }

        return [
            'ok' => true,
            'message' => 'Message + Mobule Complet deposes sur le profil.'
                . ($pdfNote !== '' ? ' ' . $pdfNote : ''),
            'pdf' => $dest,
        ];
    }

    public static function handleDownload(string $dossier, array $meta = [], bool $stream = true): void
    {
        $dossier = strtoupper(trim($dossier));
        if (!preg_match('/^B-\d{3}-\d{3}$/', $dossier)) {
            http_response_code(400);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Dossier invalide.']);
            exit;
        }

        $now = new DateTime('now', new DateTimeZone('Africa/Kinshasa'));
        $pdfPath = null;
        try {
            $pdfPath = self::generatePersonalizedPdf($dossier, $meta, $now, true);
        } catch (Throwable $e) {
            $pdfPath = null;
        }
        if (!$pdfPath || !is_file($pdfPath)) {
            $tpl = self::resolveTemplate();
            if ($tpl && is_file($tpl)) {
                $pdfPath = $tpl;
            }
        }
        if (!$pdfPath || !is_file($pdfPath)) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Impossible de generer le Mobule Complet.']);
            exit;
        }

        $docsDir = self::connexionDir() . '/' . $dossier . '/docs';
        if (!is_dir($docsDir)) {
            @mkdir($docsDir, 0755, true);
        }
        $dest = $docsDir . '/' . self::DOC_FILENAME;
        @copy($pdfPath, $dest);

        self::notifyAfterDownload($dossier, $meta, $now);

        if ($stream) {
            header('Content-Type: application/pdf');
            header('Content-Length: ' . (string) filesize($pdfPath));
            header('Content-Disposition: attachment; filename="' . self::DOC_FILENAME . '"');
            header('Cache-Control: no-store');
            readfile($pdfPath);
            exit;
        }
    }

    public static function notifyAfterDownload(string $dossier, array $meta, DateTime $when): void
    {
        require_once __DIR__ . '/PfMail.php';
        require_once __DIR__ . '/PfMailTemplates.php';

        if ($meta === [] || empty($meta['email'])) {
            $meta = array_merge(PfMail::loadMeta($dossier), $meta);
        }
        $email = trim((string) ($meta['email'] ?? ''));
        $nom = trim((string) ($meta['nom_complet'] ?? 'Candidat'));
        $vars = PfMail::profileVars(array_merge($meta, [
            'dossier' => $dossier,
            'email' => $email,
            'nom_complet' => $nom,
        ]));
        $vars['date_telechargement'] = $when->format('d/m/Y');
        $vars['heure_telechargement'] = $when->format('H:i:s');

        $meta['mails'] = isset($meta['mails']) && is_array($meta['mails']) ? $meta['mails'] : [];
        $meta['mails']['module_complet_downloaded_at'] = $when->format('c');
        $meta['mails']['module_complet_download_count'] = (int) ($meta['mails']['module_complet_download_count'] ?? 0) + 1;
        PfMail::saveMeta($dossier, $meta);

        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            try {
                $tpl = PfMailTemplates::moduleCompletDownloadedCandidate();
                PfMail::sendHtml($email, $nom, $tpl['subject'], $tpl['html'], $vars);
            } catch (Throwable $e) {
            }
        }

        try {
            $agency = PfMail::agencyInbox();
            $tplA = PfMailTemplates::moduleCompletDownloadedAgency();
            PfMail::sendHtml($agency, 'Paisible Fly', $tplA['subject'], $tplA['html'], $vars);
        } catch (Throwable $e) {
        }

        self::pushStudentNotif($dossier, [
            'id' => 'module:dl:' . $when->format('YmdHis'),
            'type' => 'download',
            'title' => 'Mobule Complet telecharge',
            'body' => 'Merci — votre Mobule Complet a bien ete telecharge le '
                . $when->format('d/m/Y') . ' a ' . $when->format('H:i') . '.',
            'action' => '',
            'unread' => true,
        ]);
        self::pushAdminNotif([
            'id' => 'module:dl:' . $dossier . ':' . $when->format('YmdHis'),
            'type' => 'module_download',
            'title' => 'Mobule Complet telecharge',
            'body' => 'Le candidat ' . $dossier . ' (' . $nom . ') a telecharge le Mobule Complet.',
            'dossier' => $dossier,
            'unread' => true,
        ]);
    }

    public static function generatePersonalizedPdf(
        string $dossier,
        array $meta,
        DateTime $stamp,
        bool $withDownloadStamp
    ): ?string {
        require_once dirname(__DIR__) . '/vendor/tecnickcom/tcpdf/tcpdf.php';
        require_once __DIR__ . '/PfMail.php';

        if ($meta === [] || empty($meta['nom_complet'])) {
            $meta = array_merge(PfMail::loadMeta($dossier), $meta);
        }

        $template = self::resolveTemplate();
        if (!$template) {
            throw new RuntimeException('Placez module.pdf dans public_html/templates/');
        }
        self::loadFpdi();
        if (!class_exists('\\setasign\\Fpdi\\Tcpdf\\Fpdi', false)
            && !class_exists('\\setasign\\Fpdi\\Fpdi', false)) {
            throw new RuntimeException('FPDI introuvable (vendor/setasign/fpdi).');
        }

        $nom = self::stylishName((string) ($meta['nom_complet'] ?? 'Candidat'));
        $programme = trim((string) ($meta['programme'] ?? '-'));
        $filiere = trim((string) ($meta['filiere'] ?? '-'));
        $pct = isset($meta['pourcentage']) && $meta['pourcentage'] !== ''
            ? ((int) $meta['pourcentage']) . ' %'
            : '-';
        $email = trim((string) ($meta['email'] ?? '-'));
        $tel = trim((string) ($meta['telephone'] ?? '-'));
        $photoPath = self::resolvePhotoPath($dossier);

        $outDir = self::generatedDir() . '/modules';
        if (!is_dir($outDir)) {
            @mkdir($outDir, 0755, true);
        }
        $outPath = $outDir . '/mobule_' . $dossier . '_' . $stamp->format('YmdHis') . '.pdf';

        if (class_exists('\\setasign\\Fpdi\\Tcpdf\\Fpdi', false)) {
            $pdf = new \setasign\Fpdi\Tcpdf\Fpdi('P', 'mm', 'A4', true, 'UTF-8', false);
        } else {
            $pdf = new \setasign\Fpdi\Fpdi('P', 'mm', 'A4', true, 'UTF-8', false);
        }
        $pdf->SetCreator('Paisible Fly Agency');
        $pdf->SetAuthor('Paisible Fly Agency');
        $pdf->SetTitle('Mobule Complet — ' . $nom);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetAutoPageBreak(false);

        $pageCount = $pdf->setSourceFile($template);
        for ($i = 1; $i <= $pageCount; $i++) {
            $tplId = $pdf->importPage($i);
            $size = $pdf->getTemplateSize($tplId);
            $pdf->AddPage($size['orientation'] ?? 'P', [$size['width'], $size['height']]);
            $pdf->useTemplate($tplId, 0, 0, $size['width'], $size['height']);

            if ($i === 1) {
                self::overlayPage1($pdf, $nom, $programme, $filiere, $pct, $email, $tel, $photoPath);
            }
            if ($i === 3 || ($pageCount < 3 && $i === $pageCount)) {
                self::overlayPage3($pdf, $stamp, $withDownloadStamp);
            }
        }

        $pdf->Output($outPath, 'F');
        return is_file($outPath) ? $outPath : null;
    }

    private static function stylishName(string $name): string
    {
        $name = trim(preg_replace('/\s+/', ' ', $name));
        if ($name === '') {
            return 'CANDIDAT';
        }
        if (function_exists('mb_strtoupper')) {
            return mb_strtoupper($name, 'UTF-8');
        }
        return strtoupper($name);
    }

    /**
     * Page 1 — textes + photo ronde uniquement (aucun fond orange ajoute).
     * Mesures fournies (image 595×842 pt ≈ A4) converties en mm.
     */
    private static function overlayPage1(
        $pdf,
        string $nom,
        string $programme,
        string $filiere,
        string $pct,
        string $email,
        string $tel,
        ?string $photoPath
    ): void {
        /* Echelle : 595 pt → 210 mm | 842 pt → 297 mm */
        $sx = 210.0 / 595.0;
        $sy = 297.0 / 842.0;

        /*
         * Photo ronde : 3,6 cm × 3,6 cm, a cheval gris / jaune.
         * Bandeau jaune commence a ~100 pt du bord gauche.
         * Centre photo ≈ milieu du chevauchement gris/jaune.
         */
        $photoD = 36.0; /* 3,6 cm */
        $yellowLeft = 100.0 * $sx;   /* ~35.3 mm */
        $greyRight = 197.0 * $sx;    /* ~69.5 mm */
        $photoCx = ($yellowLeft + $greyRight) / 2.0;
        $yellowH = 212.0 * $sy;      /* ~74.8 mm */
        $photoX = $photoCx - ($photoD / 2.0);
        $photoY = max(4.0, ($yellowH - $photoD) / 2.0);

        self::placeCircularPhoto($pdf, $photoPath, $photoX, $photoY, $photoD);

        /* Textes dans le bandeau jaune, a droite de la photo — sans fond */
        $textX = $photoX + $photoD + 4.5;
        $textW = 210.0 - $textX - 8.0;
        $nameY = $photoY + 2.0;

        $pdf->SetTextColor(18, 18, 22);
        $pdf->SetFont('times', 'BI', 17);
        $pdf->SetXY($textX, $nameY);
        $pdf->Cell($textW, 7.5, self::clip($pdf, $nom, $textW), 0, 0, 'L');

        $lines = [
            'Programme : ' . $programme,
            'Filiere : ' . $filiere,
            'Analyse du profil : ' . $pct,
            'E-mail : ' . $email,
            'Telephone : ' . $tel,
        ];
        $y = $nameY + 9.0;
        foreach ($lines as $i => $line) {
            $pdf->SetFont('helvetica', $i === 0 ? 'B' : '', 7.8);
            $pdf->SetTextColor(28, 28, 32);
            $pdf->SetXY($textX, $y);
            $pdf->Cell($textW, 3.5, self::clip($pdf, $line, $textW), 0, 0, 'L');
            $y += 4.15;
        }
    }

    private static function overlayPage3($pdf, DateTime $stamp, bool $withStamp): void
    {
        if (!$withStamp) {
            return;
        }
        $date = $stamp->format('d / m / Y');
        $heure = $stamp->format('H:i:s');

        $pdf->SetFillColor(255, 255, 255);
        $pdf->Rect(148, 203.5, 52, 6, 'F');
        $pdf->Rect(155, 275.5, 42, 6, 'F');

        $pdf->SetTextColor(20, 20, 25);
        $pdf->SetFont('helvetica', 'B', 10);
        /* Après « Fait à Kinshasa, le » — un peu plus haut + date espacée */
        $pdf->SetXY(148, 203.8);
        $pdf->Cell(54, 5, $date, 0, 0, 'L');

        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->SetXY(155, 276);
        $pdf->Cell(45, 5, $heure, 0, 0, 'L');
    }

    private static function placeCircularPhoto($pdf, ?string $srcPath, float $x, float $y, float $diameter): void
    {
        /* Fond blanc derriere la photo ronde uniquement */
        $cx = $x + $diameter / 2;
        $cy = $y + $diameter / 2;
        $r = $diameter / 2;
        $pdf->SetFillColor(255, 255, 255);
        $pdf->Circle($cx, $cy, $r + 0.4, 0, 360, 'F');

        $bytes = self::makeCircularJpeg($srcPath, 360);
        if ($bytes === null) {
            $pdf->SetDrawColor(190, 190, 195);
            $pdf->SetLineWidth(0.3);
            $pdf->Circle($cx, $cy, $r, 0, 360, 'D');
            return;
        }
        try {
            if (method_exists($pdf, 'setJPEGQuality')) {
                $pdf->setJPEGQuality(92);
            }
            $pdf->Image('@' . $bytes, $x, $y, $diameter, $diameter, 'JPG', '', '', false, 300, '', false, false, 0, false, false, false);
            $pdf->SetDrawColor(255, 255, 255);
            $pdf->SetLineWidth(0.55);
            $pdf->Circle($cx, $cy, $r, 0, 360, 'D');
            $pdf->SetDrawColor(55, 55, 60);
            $pdf->SetLineWidth(0.25);
            $pdf->Circle($cx, $cy, $r, 0, 360, 'D');
        } catch (Throwable $e) {
        }
    }

    private static function makeCircularJpeg(?string $srcPath, int $size): ?string
    {
        if (!$srcPath || !is_file($srcPath) || !function_exists('imagecreatefromstring')) {
            return null;
        }
        $raw = @file_get_contents($srcPath);
        if ($raw === false || strlen($raw) < 40) {
            return null;
        }
        $src = @imagecreatefromstring($raw);
        if (!$src) {
            return null;
        }
        $sw = imagesx($src);
        $sh = imagesy($src);
        if ($sw < 2 || $sh < 2) {
            imagedestroy($src);
            return null;
        }
        $side = min($sw, $sh);
        $sx = (int) (($sw - $side) / 2);
        $sy = (int) max(0, ($sh - $side) / 2 - $side * 0.06);
        $square = imagecreatetruecolor($size, $size);
        imagecopyresampled($square, $src, 0, 0, $sx, $sy, $size, $size, $side, $side);
        imagedestroy($src);

        $out = imagecreatetruecolor($size, $size);
        $white = imagecolorallocate($out, 255, 255, 255);
        imagefilledrectangle($out, 0, 0, $size, $size, $white);

        $cx = (int) ($size / 2);
        $cy = (int) ($size / 2);
        $r2 = (int) (($size / 2 - 1) * ($size / 2 - 1));
        for ($yy = 0; $yy < $size; $yy++) {
            $dy = $yy - $cy;
            $dy2 = $dy * $dy;
            for ($xx = 0; $xx < $size; $xx++) {
                $dx = $xx - $cx;
                if (($dx * $dx + $dy2) <= $r2) {
                    imagesetpixel($out, $xx, $yy, imagecolorat($square, $xx, $yy));
                }
            }
        }
        imagedestroy($square);

        ob_start();
        imagejpeg($out, null, 90);
        $bytes = ob_get_clean();
        imagedestroy($out);
        return is_string($bytes) && strlen($bytes) > 50 ? $bytes : null;
    }

    private static function clip($pdf, string $text, float $maxWidthMm): string
    {
        $text = trim(preg_replace('/\s+/', ' ', $text));
        if ($text === '') {
            return '-';
        }
        while ($pdf->GetStringWidth($text) > $maxWidthMm && strlen($text) > 3) {
            if (function_exists('mb_substr')) {
                $text = mb_substr($text, 0, mb_strlen($text) - 1) . '...';
            } else {
                $text = substr($text, 0, -1) . '...';
            }
        }
        return $text;
    }

    private static function writeAgencyMessage(string $dossier, string $pdfDest): void
    {
        $dir = self::connexionDir() . '/' . $dossier;
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $msgFile = $dir . '/message.json';
        $docsMeta = [];
        if (is_file($msgFile)) {
            $prev = json_decode((string) @file_get_contents($msgFile), true);
            if (is_array($prev) && !empty($prev['docs']) && is_array($prev['docs'])) {
                foreach ($prev['docs'] as $d) {
                    if (is_array($d) && !empty($d['name']) && !self::isModuleDocName((string) $d['name'])) {
                        $docsMeta[(string) $d['name']] = $d;
                    }
                }
            }
        }
        if ($pdfDest !== '' && is_file($pdfDest)) {
            $docsMeta[self::DOC_FILENAME] = [
                'name' => self::DOC_FILENAME,
                'uploaded_at' => date('c'),
                'kind' => 'module_complet',
                'size' => filesize($pdfDest),
            ];
        }
        $ticketId = 'T' . date('YmdHis') . substr(md5($dossier . 'mobule'), 0, 6);
        $payload = [
            'dossier' => $dossier,
            'texte' => self::MESSAGE_TEXT,
            'updated_at' => date('c'),
            'allow_reply' => false,
            'allow_file' => false,
            'ticket_id' => $ticketId,
            'replied' => false,
            'unread' => true,
            'source' => 'frais_module_complet',
            'docs' => array_values($docsMeta),
        ];
        @file_put_contents(
            $msgFile,
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | (defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0)),
            LOCK_EX
        );
    }

    private static function pushStudentNotif(string $dossier, array $item): void
    {
        if (!is_file(__DIR__ . '/PfNotif.php')) {
            return;
        }
        require_once __DIR__ . '/PfNotif.php';
        if (class_exists('PfNotif', false)) {
            PfNotif::push($dossier, $item);
        }
    }

    private static function pushAdminNotif(array $item): void
    {
        if (!is_file(__DIR__ . '/PfAdminNotif.php')) {
            return;
        }
        require_once __DIR__ . '/PfAdminNotif.php';
        if (class_exists('PfAdminNotif', false)) {
            PfAdminNotif::push($item);
        }
    }

    private static function resolvePhotoPath(string $dossier): ?string
    {
        if (is_file(__DIR__ . '/ReminderStore.php')) {
            require_once __DIR__ . '/ReminderStore.php';
            if (function_exists('findDossierPhotoPath')) {
                $p = findDossierPhotoPath(
                    $dossier,
                    self::rootDir(),
                    self::rootDir() . '/uploads',
                    self::generatedDir(),
                    self::connexionDir()
                );
                if ($p && is_file($p)) {
                    return $p;
                }
            }
        }
        $dirs = [
            self::connexionDir() . '/' . $dossier,
            self::generatedDir(),
            self::rootDir() . '/uploads',
            self::rootDir() . '/uploads/photos',
        ];
        $exts = ['jpg', 'jpeg', 'png', 'JPG', 'JPEG', 'PNG'];
        foreach ($dirs as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            foreach ($exts as $ext) {
                $try = $dir . '/' . $dossier . '.' . $ext;
                if (is_file($try)) {
                    return $try;
                }
            }
            foreach (['photo.jpg', 'photo.jpeg', 'photo.png', 'profil.jpg', 'profile.jpg'] as $name) {
                $try = $dir . '/' . $name;
                if (is_file($try)) {
                    return $try;
                }
            }
            foreach (@scandir($dir) ?: [] as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                if (!preg_match('/\.(jpe?g|png)$/i', $entry)) {
                    continue;
                }
                if (stripos($entry, $dossier) !== false) {
                    return $dir . '/' . $entry;
                }
            }
        }
        return null;
    }

    private static function loadFpdi(): void
    {
        if (class_exists('\\setasign\\Fpdi\\Tcpdf\\Fpdi', false)
            || class_exists('\\setasign\\Fpdi\\Fpdi', false)) {
            return;
        }
        $roots = [
            dirname(__DIR__) . '/vendor/setasign/fpdi',
            self::rootDir() . '/vendor/setasign/fpdi',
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
