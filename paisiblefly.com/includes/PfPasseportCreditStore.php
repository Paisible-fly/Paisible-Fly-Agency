<?php
/**
 * Dossiers Passeport à crédit. Référence : PC-XXX-XXX
 */
class PfPasseportCreditStore
{
    public static function dataDir(): string
    {
        $dir = dirname(__DIR__) . '/generated/passeport-credit';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        foreach (['pdf', 'pieces'] as $sub) {
            $path = $dir . '/' . $sub;
            if (!is_dir($path)) {
                @mkdir($path, 0755, true);
            }
        }
        return $dir;
    }

    public static function priceFor(string $plan, string $loc): string
    {
        return '200 USD';
    }

    public static function nextCode(): string
    {
        $dir = self::dataDir();
        for ($i = 0; $i < 40; $i++) {
            $code = sprintf('PC-%03d-%03d', random_int(0, 999), random_int(0, 999));
            if (!is_file($dir . '/' . $code . '.json')) {
                return $code;
            }
        }
        return sprintf('PC-%03d-%03d', random_int(0, 999), random_int(0, 999));
    }

    /** @param array<string,string> $data */
    public static function save(string $code, array $data, string $pdfPath, string $piecePath = ''): void
    {
        $row = [
            'code' => $code,
            'status' => 'en_cours',
            'objet' => 'Passeport à crédit',
            'email' => (string) ($data['email'] ?? ''),
            'telephone' => (string) ($data['telephone'] ?? ''),
            'prenom' => (string) ($data['prenom'] ?? ''),
            'nom' => (string) ($data['nom'] ?? ''),
            'postnom' => (string) ($data['post-nom'] ?? ''),
            'declared_paid' => strtolower((string) ($data['deja-paye'] ?? '')) === 'oui',
            'pdf_path' => $pdfPath,
            'piece_path' => $piecePath,
            'created_at' => date('c'),
            'payload' => $data,
        ];
        $json = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json === false) {
            return;
        }
        @file_put_contents(self::dataDir() . '/' . $code . '.json', $json);
    }

    /** @return array<string,mixed>|null */
    public static function findByCode(string $code): ?array
    {
        $code = strtoupper(trim($code));
        if (!preg_match('/^PC-\d{3}-\d{3}$/', $code)) {
            return null;
        }
        $path = self::dataDir() . '/' . $code . '.json';
        if (!is_file($path)) {
            return null;
        }
        $row = json_decode((string) file_get_contents($path), true);
        return is_array($row) ? $row : null;
    }

    public static function pdfPath(string $code): string
    {
        $safe = preg_replace('/[^A-Z0-9\-]/', '', strtoupper($code)) ?? '';
        return self::dataDir() . '/pdf/' . $safe . '-formulaire.pdf';
    }

    /**
     * @param array<string,string> $data
     */
    public static function mailDossier(string $code, array $data, string $pdfPath): bool
    {
        $email = trim((string) ($data['email'] ?? ''));
        $nom = trim(implode(' ', array_filter([
            (string) ($data['prenom'] ?? ''),
            (string) ($data['nom'] ?? ''),
            (string) ($data['post-nom'] ?? ''),
        ])));
        $safeCode = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');
        $safeNom = htmlspecialchars($nom, ENT_QUOTES, 'UTF-8');
        $client = '<p>Bonjour' . ($safeNom !== '' ? ' ' . $safeNom : '') . ',</p>'
            . '<p>Nous avons bien reçu votre demande de <strong>passeport à crédit</strong>.</p>'
            . '<p>Votre référence dossier est <strong>' . $safeCode . '</strong>.</p>'
            . '<p>Le formulaire PDF est joint à ce message. Imprimez-le et conservez-le.</p>'
            . '<p>Paisible Fly – Agency</p>';
        $ok = self::sendMail($email, $nom !== '' ? $nom : $email, 'Passeport à crédit ' . $code, $client, $pdfPath);
        $agency = '<p>Nouvelle demande de <strong>passeport à crédit</strong>.</p>'
            . '<p>Référence : <strong>' . $safeCode . '</strong>'
            . ($safeNom !== '' ? ' — ' . $safeNom : '')
            . ($email !== '' ? '<br>E-mail : ' . htmlspecialchars($email, ENT_QUOTES, 'UTF-8') : '')
            . '</p>';
        self::sendMail('infos@paisiblefly.com', 'Paisible Fly', 'Passeport à crédit ' . $code, $agency, $pdfPath);
        return $ok;
    }

    private static function sendMail(string $to, string $name, string $subject, string $html, string $pdfPath): bool
    {
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $mailFile = __DIR__ . '/PfMail.php';
        if (is_file($mailFile)) {
            require_once $mailFile;
            if (class_exists('PfMail', false) && method_exists('PfMail', 'createMailer')) {
                try {
                    $m = PfMail::createMailer();
                    $m->clearAddresses();
                    if (method_exists($m, 'clearAttachments')) {
                        $m->clearAttachments();
                    }
                    $m->addAddress($to, $name !== '' ? $name : $to);
                    $m->Subject = $subject;
                    $m->isHTML(true);
                    $m->Body = $html;
                    $m->AltBody = trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $html))));
                    if ($pdfPath !== '' && is_file($pdfPath)) {
                        $m->addAttachment($pdfPath, basename($pdfPath), 'base64', 'application/pdf');
                    }
                    $m->send();
                    return true;
                } catch (Throwable $e) {
                    return false;
                }
            }
        }
        $headers = "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nFrom: Paisible Fly <infos@paisiblefly.com>\r\n";
        return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $html, $headers);
    }
}
