<?php
/**
 * Fonctions utilitaires — validation, sécurité, numéro de dossier
 */

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Génère un numéro de dossier unique au format B-XXX-XXX (B- + 6 chiffres).
 * Si un numéro client valide et libre est fourni, il est réutilisé.
 */
function generateDossierNumber($generatedDir, $preferred = '')
{
    if (!is_dir($generatedDir)) {
        mkdir($generatedDir, 0755, true);
    }

    $used = [];

    $existingPdf = glob($generatedDir . '/accuse_*.pdf') ?: [];
    foreach ($existingPdf as $file) {
        if (preg_match('/accuse_(B-\d{3}-\d{3})_/i', basename($file), $m)) {
            $used[strtoupper($m[1])] = true;
        }
    }

    $uploadsDir = dirname($generatedDir) . '/uploads';
    if (is_dir($uploadsDir)) {
        foreach (glob($uploadsDir . '/B-*.{jpg,jpeg,png,JPG,JPEG,PNG}', GLOB_BRACE) ?: [] as $file) {
            if (preg_match('/^(B-\d{3}-\d{3})\./i', basename($file), $m)) {
                $used[strtoupper($m[1])] = true;
            }
        }
    }

    $preferred = strtoupper(trim((string) $preferred));
    if (preg_match('/^B-\d{3}-\d{3}$/', $preferred) && !isset($used[$preferred])) {
        return $preferred;
    }

    do {
        $part1 = str_pad((string) random_int(0, 999), 3, '0', STR_PAD_LEFT);
        $part2 = str_pad((string) random_int(0, 999), 3, '0', STR_PAD_LEFT);
        $number = "B-{$part1}-{$part2}";
    } while (isset($used[$number]));

    return $number;
}

/**
 * Renomme la photo uploadée avec le n° de dossier : B-XXX-XXX.jpg|png
 */
function renamePhotoToDossier($photoPath, $dossierNumber)
{
    if (!$photoPath || !is_file($photoPath)) {
        return $photoPath;
    }

    $ext = strtolower(pathinfo($photoPath, PATHINFO_EXTENSION));
    if ($ext === 'jpeg') {
        $ext = 'jpg';
    }
    if (!in_array($ext, ['jpg', 'png'], true)) {
        $ext = 'jpg';
    }

    $safeDossier = strtoupper(preg_replace('/[^A-Z0-9\-]/', '', (string) $dossierNumber));
    if (!preg_match('/^B-\d{3}-\d{3}$/', $safeDossier)) {
        return $photoPath;
    }

    $dest = dirname($photoPath) . DIRECTORY_SEPARATOR . $safeDossier . '.' . $ext;

    // Déjà correctement nommé
    if (basename($photoPath) === basename($dest)) {
        return $photoPath;
    }

    if (is_file($dest)) {
        @unlink($dest);
    }

    if (@rename($photoPath, $dest) && is_file($dest)) {
        return $dest;
    }

    if (@copy($photoPath, $dest) && is_file($dest)) {
        @unlink($photoPath);
        return $dest;
    }

    return $photoPath;
}

/**
 * Valide et nettoie les données POST du formulaire.
 *
 * @return array{data: array<string, string>, errors: array<string, string>}
 */
function validateFormData($post)
{
    $errors = [];
    $data = [];

    $required = [
        'nom_complet' => 'Nom complet',
        'lieu_naissance' => 'Lieu de naissance',
        'date_naissance' => 'Date de naissance',
        'adresse' => 'Adresse',
        'statut' => 'Statut',
        'email' => 'E-mail',
        'telephone' => 'Téléphone',
        'nationalite' => 'Nationalité',
        'genre' => 'Genre',
        'employe' => 'Employé(e)',
        'niveau_etudes' => 'Niveau d\'études',
        'annee_etudes' => 'Année d\'études',
        'institution' => 'Nom d\'institution',
        'section_faculte' => 'Section/Faculté',
        'pourcentage' => 'Pourcentage',
        'distingue' => 'Avez-vous distingué ?',
        'programme' => 'Programme',
        'pays_postuler' => 'Pays où postuler',
    ];

    foreach ($required as $field => $label) {
        $value = trim((string) ($post[$field] ?? ''));
        if ($value === '') {
            $errors[$field] = "Le champ « {$label} » est obligatoire.";
        } else {
            // Protection XSS : on stocke le texte brut ; échappement à l'affichage
            $data[$field] = strip_tags($value);
        }
    }

    if (!empty($data['email'])) {
        $email = strtolower(trim((string) $data['email']));
        $data['email'] = $email;
        $emailOk = (bool) filter_var($email, FILTER_VALIDATE_EMAIL);
        if ($emailOk) {
            // Exige un domaine avec extension (ex. gmail.com) — bloque "nom@gmail"
            $domain = substr(strrchr($email, '@') ?: '', 1);
            if ($domain === '' || strpos($domain, '.') === false || preg_match('/\s/', $email)) {
                $emailOk = false;
            } else {
                $tld = substr(strrchr($domain, '.') ?: '', 1);
                if ($tld === '' || strlen($tld) < 2) {
                    $emailOk = false;
                }
            }
        }
        if (!$emailOk) {
            $errors['email'] = 'Veuillez bien écrire votre adresse e-mail (ex. : nom@gmail.com).';
        }
    } else {
        $errors['email'] = 'Veuillez bien écrire votre adresse e-mail (ex. : nom@gmail.com).';
    }

    if (!empty($data['date_naissance'])) {
        $d = DateTime::createFromFormat('Y-m-d', $data['date_naissance']);
        if (!$d || $d->format('Y-m-d') !== $data['date_naissance']) {
            $errors['date_naissance'] = 'Date de naissance invalide.';
        }
    }

    if (isset($data['pourcentage'])) {
        $pct = filter_var($data['pourcentage'], FILTER_VALIDATE_INT);
        if ($pct === false || $pct < 0 || $pct > 100) {
            $errors['pourcentage'] = 'Le pourcentage doit être entre 0 et 100.';
        } else {
            $data['pourcentage'] = (string) $pct;
        }
    }

    $telephoneDigits = preg_replace('/\D+/', '', $data['telephone'] ?? '');
    if ($telephoneDigits !== null && strlen($telephoneDigits) < 8) {
        $errors['telephone'] = 'Numéro de téléphone invalide.';
    }

    $programme = $data['programme'] ?? '';
    $filiere = trim((string) ($post['filiere'] ?? ''));

    if (in_array($programme, ['Enseignements Supérieures (Bachelor)', 'Mastère'], true)) {
        if ($filiere === '') {
            $errors['filiere'] = 'Veuillez sélectionner une filière.';
        } else {
            $data['filiere'] = strip_tags($filiere);
        }
    } else {
        $data['filiere'] = $programme === 'Doctorat en administration des affaires (DBA)'
            ? 'DBA — Leadership, Data, IA et Finance Durable'
            : ($programme === 'Formation Professionnelle'
                ? 'Formation IA pour dirigeants'
                : 'N/A');
    }

    if (($data['employe'] ?? '') === 'Oui') {
        $profession = trim((string) ($post['profession'] ?? ''));
        if ($profession === '') {
            $errors['profession'] = 'Veuillez indiquer votre profession.';
        } else {
            $data['profession'] = strip_tags($profession);
        }
    } else {
        $data['profession'] = 'Non applicable';
    }

    $data['code_pays'] = strtoupper(preg_replace('/[^A-Z]/', '', (string) ($post['code_pays'] ?? 'CD')));
    if ($data['code_pays'] === '') {
        $data['code_pays'] = 'CD';
    }

    $data['dossier_number_preferred'] = strtoupper(trim((string) ($post['dossier_number'] ?? '')));

    $allowed = [
        'statut' => ['Célibataire', 'Marié(e)', 'Divorcé(e)', 'Autre'],
        'genre' => ['Masculin', 'Féminin'],
        'employe' => ['Oui', 'Non'],
        'distingue' => ['OUI', 'NON'],
        'pays_postuler' => ['France'],
        'programme' => [
            'Enseignements Supérieures (Bachelor)',
            'Doctorat en administration des affaires (DBA)',
            'Formation Professionnelle',
            'Mastère',
        ],
        'niveau_etudes' => [
            'Diplômé d\'Etat D6',
            'Diplôme Collégiale',
            'Diplôme de Graduat (BAC+3)',
            'Diplôme de Licence (BAC+5)',
        ],
    ];

    foreach ($allowed as $field => $values) {
        if (isset($data[$field]) && !in_array($data[$field], $values, true)) {
            $errors[$field] = 'Valeur non autorisée.';
        }
    }

    return ['data' => $data, 'errors' => $errors];
}

/**
 * Valide le fichier photo uploadé.
 * Si $dossierNumber est fourni (B-XXX-XXX), le fichier est enregistré sous ce nom.
 *
 * @return array{path: string, errors: array<string, string>}
 */
function validatePhotoUpload($file, $config, $dossierNumber = '')
{
    $errors = [];

    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['path' => '', 'errors' => ['photo' => 'La photo d\'identité est obligatoire.']];
    }

    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['path' => '', 'errors' => ['photo' => 'Erreur lors du téléversement de la photo.']];
    }

    if (($file['size'] ?? 0) > $config['upload']['max_size']) {
        return ['path' => '', 'errors' => ['photo' => 'La photo ne doit pas dépasser 5 Mo.']];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    if (!in_array($mime, $config['upload']['allowed_mime'], true)) {
        return ['path' => '', 'errors' => ['photo' => 'Formats acceptés : JPG et PNG uniquement.']];
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $config['upload']['allowed_ext'], true)) {
        return ['path' => '', 'errors' => ['photo' => 'Extension de fichier non autorisée.']];
    }
    if ($ext === 'jpeg') {
        $ext = 'jpg';
    }

    $uploadDir = $config['paths']['uploads'];
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $safeDossier = strtoupper(preg_replace('/[^A-Z0-9\-]/', '', (string) $dossierNumber));
    if (preg_match('/^B-\d{3}-\d{3}$/', $safeDossier)) {
        $filename = $safeDossier . '.' . $ext;
    } else {
        $filename = 'photo_' . bin2hex(random_bytes(8)) . '.' . $ext;
    }

    $dest = $uploadDir . '/' . $filename;
    if (is_file($dest)) {
        @unlink($dest);
    }

    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return ['path' => '', 'errors' => ['photo' => 'Impossible d\'enregistrer la photo.']];
    }

    return ['path' => $dest, 'errors' => []];
}

/**
 * Formate une date Y-m-d en JJ/MM/AAAA.
 */
function formatDateFr($date)
{
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d ? $d->format('d/m/Y') : $date;
}

/**
 * Réponse JSON standardisée.
 */
function jsonResponse($payload, $code = 200)
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}
