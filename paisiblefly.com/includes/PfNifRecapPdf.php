<?php
/**
 * PDF récapitulatif d’une demande NIF (tous les champs du formulaire).
 */
class PfNifRecapPdf
{
    /**
     * @param array<string,mixed> $payload
     */
    public static function generate(array $payload, string $code, string $outPath = ''): string
    {
        $code = strtoupper(trim($code));
        $safe = preg_replace('/[^A-Z0-9\-]/', '', $code) ?: 'NIF';
        if ($outPath === '') {
            $dir = dirname(__DIR__) . '/generated/nif/pdf';
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            $outPath = $dir . '/' . $safe . '-recap.pdf';
        }
        $dir = dirname($outPath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $rows = self::rows($payload, $code);
        $pdf = self::buildPdf($rows, $code);
        if (@file_put_contents($outPath, $pdf) === false) {
            throw new RuntimeException('Impossible d’écrire le PDF NIF.');
        }
        return $outPath;
    }

    /**
     * @param array<string,mixed> $payload
     * @return list<array{0:string,1:string}>
     */
    public static function rows(array $payload, string $code): array
    {
        $labels = [
            'code' => 'Code dossier',
            'nom' => 'Nom',
            'postnom' => 'Post-nom',
            'prenom' => 'Prénom',
            'date_naissance' => 'Date de naissance',
            'lieu_naissance' => 'Lieu de naissance',
            'sexe' => 'Sexe',
            'genre' => 'Genre',
            'etat_civil' => 'État civil',
            'nationalite' => 'Nationalité',
            'email' => 'E-mail',
            'telephone' => 'Téléphone',
            'type_piece' => 'Type de pièce',
            'numero_piece' => 'Numéro de pièce',
            'profession' => 'Profession',
            'employeur' => 'Employeur',
            'avenue' => 'Avenue',
            'quartier' => 'Quartier',
            'commune' => 'Commune',
            'ville' => 'Ville',
            'province' => 'Province',
            'adresse' => 'Adresse',
            'paiement' => 'Paiement',
            'objet' => 'Objet',
            'message' => 'Message',
        ];
        $skip = [
            'piece_path', 'pdf_path', 'preuve_paiement_path', 'preuve_paiement',
            'notification_pdf', 'tmp_name', 'error', 'size', 'type',
            'admin_paye', 'bank_paye', 'nif_en_cours', 'nif_en_cours_at',
            'paiement_at', 'bank_paye_at',
        ];
        $out = [['Code dossier', $code]];
        $seen = ['code' => true];
        foreach ($labels as $k => $lab) {
            if ($k === 'code') {
                continue;
            }
            $v = $payload[$k] ?? '';
            if (is_array($v)) {
                $v = json_encode($v, JSON_UNESCAPED_UNICODE);
            }
            $v = trim((string) $v);
            if ($v === '') {
                continue;
            }
            $out[] = [$lab, $v];
            $seen[$k] = true;
        }
        foreach ($payload as $k => $v) {
            $k = (string) $k;
            if (isset($seen[$k]) || in_array($k, $skip, true) || (isset($k[0]) && $k[0] === '_')) {
                continue;
            }
            if (is_array($v) || is_object($v)) {
                continue;
            }
            $v = trim((string) $v);
            if ($v === '' || strlen($v) > 400) {
                continue;
            }
            if (preg_match('/path|file|tmp|csrf|token|password/i', $k)) {
                continue;
            }
            $lab = ucfirst(str_replace('_', ' ', $k));
            $out[] = [$lab, $v];
        }
        return $out;
    }

    /**
     * @param list<array{0:string,1:string}> $rows
     */
    private static function buildPdf(array $rows, string $code): string
    {
        $lines = [];
        $lines[] = self::pdfText('PAISIBLE FLY — Demande NIF', 16, true);
        $lines[] = self::pdfText('Récapitulatif du formulaire  ·  ' . $code, 11, false);
        $lines[] = self::pdfText('Émis le ' . date('d/m/Y H:i') . ' (Afrique/Kinshasa)', 9, false);
        $lines[] = '';
        foreach ($rows as $row) {
            $lines[] = self::pdfText($row[0], 9, true);
            foreach (self::wrap($row[1], 92) as $w) {
                $lines[] = self::pdfText($w, 11, false);
            }
            $lines[] = '';
        }

        $pageH = 842;
        $margin = 48;
        $yStart = $pageH - 56;
        $lineH = 14;
        $pages = [];
        $buf = [];
        $y = $yStart;
        foreach ($lines as $item) {
            if ($item === '') {
                $y -= 8;
                continue;
            }
            if ($y < 56) {
                $pages[] = $buf;
                $buf = [];
                $y = $yStart;
            }
            $size = (int) ($item['size'] ?? 11);
            $y -= ($size === 16 ? 20 : $lineH);
            $buf[] = ['y' => $y, 'item' => $item];
        }
        if ($buf) {
            $pages[] = $buf;
        }
        if (!$pages) {
            $pages[] = [];
        }

        $nPages = count($pages);
        $objs = [];
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = [];
        $nextId = 3;
        $pageIds = [];
        $contentIds = [];
        for ($p = 0; $p < $nPages; $p++) {
            $pageIds[$p] = $nextId++;
            $contentIds[$p] = $nextId++;
            $kids[] = $pageIds[$p] . ' 0 R';
        }
        $fontId = $nextId++;
        $boldId = $nextId++;
        $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $nPages . ' >>';
        for ($p = 0; $p < $nPages; $p++) {
            $stream = "BT\n";
            foreach ($pages[$p] as $block) {
                $it = $block['item'];
                $font = !empty($it['bold']) ? '/F2' : '/F1';
                $size = (int) $it['size'];
                $y = (float) $block['y'];
                $stream .= sprintf("%s %d Tf\n1 0 0 1 %.2f %.2f Tm\n(%s) Tj\n", $font, $size, $margin, $y, $it['pdf']);
            }
            $stream .= "ET\n";
            $objs[$pageIds[$p]] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 '
                . $fontId . ' 0 R /F2 ' . $boldId . ' 0 R >> >> /Contents ' . $contentIds[$p] . ' 0 R >>';
            $objs[$contentIds[$p]] = '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . 'endstream';
        }
        $objs[$fontId] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        $objs[$boldId] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>';

        ksort($objs, SORT_NUMERIC);
        $out = "%PDF-1.4\n";
        $xref = [0];
        foreach ($objs as $id => $body) {
            $xref[$id] = strlen($out);
            $out .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }
        $maxId = max(array_keys($objs));
        $startxref = strlen($out);
        $out .= 'xref
0 ' . ($maxId + 1) . '
';
        $out .= "0000000000 65535 f \n";
        for ($i = 1; $i <= $maxId; $i++) {
            $pos = $xref[$i] ?? 0;
            $out .= sprintf("%010d 00000 n \n", $pos);
        }
        $out .= 'trailer << /Size ' . ($maxId + 1) . ' /Root 1 0 R >>
startxref
' . $startxref . '
%%EOF';
        return $out;
    }

    /** @return array{pdf:string,size:int,bold:bool} */
    private static function pdfText(string $s, int $size, bool $bold): array
    {
        $latin = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $s);
        if (!is_string($latin) || $latin === '') {
            $latin = preg_replace('/[^\x20-\x7E]/', '?', $s) ?? $s;
        }
        $latin = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $latin);
        return ['pdf' => $latin, 'size' => $size, 'bold' => $bold];
    }

    /** @return list<string> */
    private static function wrap(string $text, int $width): array
    {
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? $text);
        if ($text === '') {
            return ['—'];
        }
        $words = explode(' ', $text);
        $lines = [];
        $cur = '';
        foreach ($words as $w) {
            $try = $cur === '' ? $w : ($cur . ' ' . $w);
            $len = function_exists('mb_strlen') ? mb_strlen($try, 'UTF-8') : strlen($try);
            if ($len > $width && $cur !== '') {
                $lines[] = $cur;
                $cur = $w;
            } else {
                $cur = $try;
            }
        }
        if ($cur !== '') {
            $lines[] = $cur;
        }
        return $lines ?: ['—'];
    }
}
