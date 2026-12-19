<?php
/**
 * Stockage des candidatures pour e-mails de rappel (J+3 / J+7)
 * + AJOUT séquence 5 courriels bourse (sans supprimer l'existant)
 */

if (is_file(__DIR__ . '/PfBourseMails.php')) {
    require_once __DIR__ . '/PfBourseMails.php';
}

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
 * — Version d'origine (J+3 / J+7) conservée
 */
function registerCandidatureForReminders($generatedDir, array $data, $dossierNumber)
{
    $dir = rappelsDir($generatedDir);
    $safe = preg_replace('/[^A-Z0-9\-]/', '', strtoupper((string) $dossierNumber));
    if ($safe === '') {
        return false;
    }

    $now = new DateTime('now', new DateTimeZone('Africa/Kinshasa'));
    $record = [
        'dossier_number'   => $safe,
        'nom_complet'      => (string) ($data['nom_complet'] ?? ''),
        'email'            => strtolower(trim((string) ($data['email'] ?? ''))),
        'telephone'        => (string) ($data['telephone'] ?? ''),
        'programme'        => (string) ($data['programme'] ?? ''),
        'filiere'          => (string) ($data['filiere'] ?? ''),
        'pourcentage'      => (int) preg_replace('/\D/', '', (string) ($data['pourcentage'] ?? '0')),
        'date_soumission'  => $now->format('d / m / Y'),
        'heure_soumission' => $now->format('H : i'),
        'submitted_at'     => $now->format('c'),
        'rappel_j3_sent'   => false,
        'rappel_j7_sent'   => false,
        'rappel_j3_at'     => null,
        'rappel_j7_at'     => null,
    ];

    $path = $dir . '/' . $safe . '.json';
    return (bool) file_put_contents(
        $path,
        json_encode($record, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
        LOCK_EX
    );
}

/**
 * AJOUT — Enregistre pour la nouvelle séquence 5 courriels bourse.
 * (ne remplace pas registerCandidatureForReminders)
 */
function registerCandidatureForBourseSequence($generatedDir, array $data, $dossierNumber)
{
    $dir = rappelsDir($generatedDir);
    $safe = preg_replace('/[^A-Z0-9\-]/', '', strtoupper((string) $dossierNumber));
    if ($safe === '') {
        return false;
    }

    $path = $dir . '/' . $safe . '.json';
    $now = new DateTime('now', new DateTimeZone('Africa/Kinshasa'));

    // Si un enregistrement existe déjà, on le complète sans écraser le reste
    $record = [];
    if (is_file($path)) {
        $existing = json_decode((string) file_get_contents($path), true);
        if (is_array($existing)) {
            $record = $existing;
        }
    }

    $record['dossier_number']   = $safe;
    $record['nom_complet']      = (string) ($data['nom_complet'] ?? ($record['nom_complet'] ?? ''));
    $record['email']            = strtolower(trim((string) ($data['email'] ?? ($record['email'] ?? ''))));
    $record['telephone']        = (string) ($data['telephone'] ?? ($record['telephone'] ?? ''));
    $record['programme']        = (string) ($data['programme'] ?? ($record['programme'] ?? ''));
    $record['filiere']          = (string) ($data['filiere'] ?? ($record['filiere'] ?? ''));
    $record['pourcentage']      = (int) preg_replace('/\D/', '', (string) ($data['pourcentage'] ?? ($record['pourcentage'] ?? '0')));
    $record['date_soumission']  = $record['date_soumission'] ?? $now->format('d / m / Y');
    $record['heure_soumission'] = $record['heure_soumission'] ?? $now->format('H : i');
    $record['submitted_at']     = $record['submitted_at'] ?? $now->format('c');

    // Flags séquence 5 (ajout)
    for ($i = 1; $i <= 5; $i++) {
        if (!array_key_exists('rappel_' . $i . '_sent', $record)) {
            $record['rappel_' . $i . '_sent'] = false;
        }
        if (!array_key_exists('rappel_' . $i . '_at', $record)) {
            $record['rappel_' . $i . '_at'] = null;
        }
    }

    // Désactive les anciens J+3/J+7 UNIQUEMENT pour cette inscription bourse
    // (évite double envoi ancien + nouveau). Les autres enregistrements restent intacts.
    $record['rappel_j3_sent'] = true;
    $record['rappel_j7_sent'] = true;
    $record['sequence_bourse'] = true;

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
 * — Version d'origine (conservée)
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

/* ============================================================
   AJOUT — helpers séquence 5 mails bourse
   ============================================================ */

function bourseReminderOffsets()
{
    if (class_exists('PfBourseMails', false)) {
        return PfBourseMails::SEQUENCE_OFFSETS;
    }
    return [
        1 => 17280,
        2 => 51840,
        3 => 103680,
        4 => 172800,
        5 => 259200,
    ];
}

function bourseReminderGaps()
{
    if (class_exists('PfBourseMails', false)) {
        return PfBourseMails::SEQUENCE_GAPS;
    }
    return [
        1 => 17280,
        2 => 34560,
        3 => 51840,
        4 => 69120,
        5 => 86400,
    ];
}

/**
 * Prochain numéro de rappel séquence bourse (1..5), ou 0.
 * Délais relatifs : étape 1 depuis soumission, puis depuis l’envoi de l’étape précédente.
 */
function nextReminderStep(array $row, DateTime $now)
{
    $gaps = bourseReminderGaps();

    for ($step = 1; $step <= 5; $step++) {
        $sentKey = 'rappel_' . $step . '_sent';
        if (!empty($row[$sentKey])) {
            continue;
        }

        if ($step === 1) {
            $baseRaw = (string) ($row['submitted_at'] ?? '');
        } else {
            $prevAt = $row['rappel_' . ($step - 1) . '_at'] ?? null;
            if (empty($prevAt)) {
                return 0;
            }
            $baseRaw = (string) $prevAt;
        }

        try {
            $base = new DateTime($baseRaw);
        } catch (Exception $e) {
            return 0;
        }
        $base->setTimezone($now->getTimezone());
        if ($base > $now) {
            return 0;
        }

        $gap = $gaps[$step] ?? null;
        if ($gap === null) {
            return 0;
        }
        $dueTs = $base->getTimestamp() + (int) $gap;
        if ($now->getTimestamp() >= $dueTs) {
            return $step;
        }
        return 0;
    }
    return 0;
}
