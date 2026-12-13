<?php
/**
 * Service d'envoi d'e-mails SMTP — PHPMailer
 */

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$phpmailerPaths = [
    dirname(__DIR__) . '/phpmailer/src/',
    dirname(__DIR__) . '/phpmailer/',
    __DIR__ . '/../phpmailer/src/',
    __DIR__ . '/../phpmailer/',
    dirname(__DIR__) . '/vendor/phpmailer/phpmailer/src/',
];

$phpmailerLoaded = false;
foreach ($phpmailerPaths as $p) {
    if (file_exists($p . 'PHPMailer.php')) {
        require_once $p . 'Exception.php';
        require_once $p . 'PHPMailer.php';
        require_once $p . 'SMTP.php';
        $phpmailerLoaded = true;
        break;
    }
}
if (!$phpmailerLoaded) {
    throw new Exception('PHPMailer introuvable');
}

class MailerService
{
    private $config;

    public function __construct($config)
    {
        $this->config = $config;
    }

    private function createMailer()
    {
        $smtp = $this->config['smtp'];
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $smtp['host'];
        $mail->SMTPAuth = true;
        $mail->Username = $smtp['username'];
        $mail->Password = $smtp['password'];
        $mail->SMTPSecure = $smtp['encryption'] === 'ssl'
            ? PHPMailer::ENCRYPTION_SMTPS
            : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = $smtp['port'];
        $mail->CharSet = 'UTF-8';
        $mail->setFrom($smtp['from_email'], $smtp['from_name']);

        return $mail;
    }

    /**
     * Accusé de réception automatique au candidat (avec PDF).
     */
    public function sendCandidateReceipt($data, $dossierNumber, $pdfPath)
    {
        $mail = $this->createMailer();
        $mail->setFrom($this->config['smtp']['from_email'], 'Paisible Fly – Agency');
        $mail->addAddress($data['email'], $data['nom_complet']);
        $mail->Subject = 'Candidature d\'études / ' . $data['nom_complet'];

        $programmeInfo = $data['programme'];
        if (!empty($data['filiere']) && $data['filiere'] !== 'N/A') {
            $programmeInfo .= ' — ' . $data['filiere'];
        }

        $verifyUrl = $this->config['verification_url'];

        $body = '<div style="font-family:Arial,sans-serif;max-width:600px;margin:0 auto;color:#333;line-height:1.6;">';
        $body .= '<p>Très cher client,</p>';
        $body .= '<p>Nous accusons réception de votre candidature au sein de notre agence pour les études concernant : '
            . '<strong>' . htmlspecialchars($programmeInfo, ENT_QUOTES, 'UTF-8') . '</strong>.</p>';
        $body .= '<p>Vous pouvez vérifier vos résultats dans 3 à 7 jours en utilisant votre numéro de dossier : '
            . '<strong>' . htmlspecialchars($dossierNumber, ENT_QUOTES, 'UTF-8') . '</strong>.</p>';
        $body .= '<p style="text-align:center;margin:30px 0;">';
        $body .= '<a href="' . htmlspecialchars($verifyUrl, ENT_QUOTES, 'UTF-8') . '" '
            . 'style="display:inline-block;background:#A51C1C;color:#ffffff;padding:14px 28px;'
            . 'text-decoration:none;border-radius:4px;font-weight:bold;">'
            . 'Vérifier vos résultats ici</a></p>';
        $body .= '<p style="font-size:12px;color:#666;">Paisible Fly – Agency<br>www.paisiblefly.com</p>';
        $body .= '</div>';

        $mail->isHTML(true);
        $mail->Body = $body;
        $mail->AltBody = "Très cher client,\n\nNous accusons réception de votre candidature pour : {$programmeInfo}.\n"
            . "Numéro de dossier : {$dossierNumber}\n"
            . "Vérifiez vos résultats : {$verifyUrl}";

        if ($pdfPath && is_file($pdfPath)) {
            $mail->addAttachment($pdfPath, 'Accuse_Reception_' . $dossierNumber . '.pdf');
        }

        $mail->send();
    }

    /**
     * Notification interne à l'agence.
     */
    public function sendAgencyNotification($data, $dossierNumber, $photoPath = null)
    {
        $mail = $this->createMailer();
        $mail->setFrom($this->config['smtp']['from_email'], 'Paisible Fly – Etudes');
        $mail->addAddress($this->config['agency_email']);
        $mail->Subject = 'Nouveau étudiant / ' . $data['nom_complet'];

        $rows = [
            'Nom Complet' => $data['nom_complet'],
            'Lieu de naissance' => $data['lieu_naissance'],
            'Date de naissance' => formatDateFr($data['date_naissance']),
            'Adresse' => $data['adresse'],
            'Statut' => $data['statut'],
            'E-mail' => $data['email'],
            'Téléphone' => $data['telephone'],
            'Code pays' => $data['code_pays'] ?? '',
            'Nationalité' => $data['nationalite'],
            'Genre' => $data['genre'],
            'Employé(e)' => $data['employe'],
            'Profession' => $data['profession'],
            'Niveau d\'études' => $data['niveau_etudes'],
            'Année d\'études' => $data['annee_etudes'],
            'Institution' => $data['institution'],
            'Section/Faculté' => $data['section_faculte'],
            'Pourcentage' => $data['pourcentage'] . '%',
            'Distingué' => $data['distingue'],
            'Programme' => $data['programme'],
            'Filière' => $data['filiere'] ?? 'N/A',
            'Pays' => $data['pays_postuler'],
            'N° Dossier' => $dossierNumber,
        ];

        $body = '<h2 style="color:#A51C1C;font-family:Arial,sans-serif;">Nouvelle candidature bourse</h2>';
        $body .= '<table border="1" cellpadding="8" cellspacing="0" style="border-collapse:collapse;width:100%;font-family:Arial,sans-serif;font-size:14px;">';
        foreach ($rows as $label => $value) {
            $body .= '<tr><td style="background:#f5f5f5;font-weight:bold;width:35%;">'
                . htmlspecialchars($label, ENT_QUOTES, 'UTF-8')
                . '</td><td>' . htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') . '</td></tr>';
        }
        $body .= '</table>';

        $mail->isHTML(true);
        $mail->Body = $body;
        $mail->AltBody = strip_tags(str_replace(['</tr>', '</td>'], ["\n", ' : '], $body));

        if ($photoPath && is_file($photoPath)) {
            $mail->addAttachment($photoPath, 'photo_candidat.' . pathinfo($photoPath, PATHINFO_EXTENSION));
        }

        $mail->send();
    }
}
