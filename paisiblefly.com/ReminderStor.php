<?php
/**
 * Stockage des candidatures pour e-mails de rappel (J+3 / J+7)
 */

function rappelsDir($generatedDir)
{
    $dir = rtrim($generatedDir, '/\\') . '/rappels';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir;
}

/**
 * Enregistre une candidature pour les rappels automatiques.
 */
function registerCandidatureForReminders($generatedDir, array $data, $dossierNumber)
{
    $dir = rappelsDir($generatedDir);
    $safe = preg_replace('/[^A-Z0-9\-]/', '', strtoupper((string) $dossierNumber));
    if ($safe === '') {
        return false;
    }

    $record = [
        'dossier_number' => $safe,
        'nom_complet'    => (string) ($data['nom_complet'] ?? ''),
        'email'          => (string) ($data['email'] ?? ''),
        'programme'      => (string) ($data['programme'] ?? ''),
        'filiere'        => (string) ($data['filiere'] ?? ''),
        'pourcentage'    => (int) preg_replace('/\D/', '', (string) ($data['pourcentage'] ?? '0')),
        'submitted_at'   => (new DateTime('now', new DateTimeZone('Africa/Kinshasa')))->format('c'),
        'rappel_j3_sent' => false,
        'rappel_j7_sent' => false,
        'rappel_j3_at'   => null,
        'rappel_j7_at'   => null,
    ];

    $path = $dir . '/' . $safe . '.json';
    return (bool) file_put_contents(
        $path,
        json_encode($record, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
        LOCK_EX
    );
}

/**
 * Charge toutes les candidatures en attente de rappel.
 *
 * @return array<int, array>
 */
function loadCandidaturesForReminders($generatedDir)
{
    $dir = rappelsDir($generatedDir);
    $files = glob($dir . '/B-*.json') ?: [];
    $list = [];
    foreach ($files as $file) {
        $raw = @file_get_contents($file);
        if ($raw === false) {
            continue;
        }
        $row = json_decode($raw, true);
        if (is_array($row) && !empty($row['email']) && !empty($row['dossier_number'])) {
            $row['_file'] = $file;
            $list[] = $row;
        }
    }
    return $list;
}

/**
 * Met à jour un enregistrement de rappel.
 */
function updateCandidatureReminder(array $record)
{
    if (empty($record['_file']) || !is_file($record['_file'])) {
        return false;
    }
    $file = $record['_file'];
    unset($record['_file']);
    return (bool) file_put_contents(
        $file,
        json_encode($record, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
        LOCK_EX
    );
}

/**
 * Corps HTML d'un e-mail de rappel.
 */
function buildReminderEmailHtml($nom, $dossier, $programmeInfo, $verifyUrl, $dayLabel)
{
    $nom = htmlspecialchars((string) $nom, ENT_QUOTES, 'UTF-8');
    $dossier = htmlspecialchars((string) $dossier, ENT_QUOTES, 'UTF-8');
    $programmeInfo = htmlspecialchars((string) $programmeInfo, ENT_QUOTES, 'UTF-8');
    $verifyUrl = htmlspecialchars((string) $verifyUrl, ENT_QUOTES, 'UTF-8');
    $dayLabel = htmlspecialchars((string) $dayLabel, ENT_QUOTES, 'UTF-8');

    return '<div style="font-family:Arial,sans-serif;max-width:600px;margin:0 auto;color:#333;line-height:1.6;">'
        . '<p>Bonjour <strong>' . $nom . '</strong>,</p>'
        . '<p>Ceci est un <strong>rappel</strong> concernant votre candidature de bourse d\'études '
        . '(<strong>' . $programmeInfo . '</strong>).</p>'
        . '<p>Votre numéro de dossier : <strong>' . $dossier . '</strong></p>'
        . '<p>Nous vous invitons à vérifier l\'évolution de votre dossier '
        . '(rappel ' . $dayLabel . ') via le lien ci-dessous :</p>'
        . '<p style="text-align:center;margin:30px 0;">'
        . '<a href="' . $verifyUrl . '" style="display:inline-block;background:#A51C1C;color:#fff;'
        . 'padding:14px 28px;text-decoration:none;border-radius:4px;font-weight:bold;">'
        . 'Vérifier vos résultats ici</a></p>'
        . '<p style="font-size:12px;color:#666;">Paisible Fly – Agency<br>www.paisiblefly.com<br>'
        . 'Si vous avez déjà vérifié votre dossier, ignorez ce message.</p>'
        . '</div>';
}
