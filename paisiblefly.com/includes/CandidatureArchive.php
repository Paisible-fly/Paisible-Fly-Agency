<?php
/**
 * Archive structurée des candidatures
 *
 * public_html/candidatures/
 * └── Nom_Prenom_B-XXX-XXX/
 *     ├── B-XXX-XXX.jpg
 *     └── donnees_candidat.json
 */

/**
 * Dossier racine candidatures/ + protection .htaccess
 * Accepte aussi "Candidatures" (C majuscule) déjà créé sur Hostinger.
 */
function candidaturesArchiveDir($rootDir)
{
    $root = rtrim($rootDir, '/\\');
    $preferred = $root . DIRECTORY_SEPARATOR . 'candidatures';
    $legacy    = $root . DIRECTORY_SEPARATOR . 'Candidatures';

    // Sur Linux (Hostinger) : "Candidatures" ≠ "candidatures"
    if (is_dir($preferred)) {
        $dir = $preferred;
    } elseif (is_dir($legacy)) {
        $dir = $legacy;
    } else {
        $dir = $preferred;
        if (!@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return null;
        }
    }

    $htaccess = $dir . DIRECTORY_SEPARATOR . '.htaccess';
    $htBody = "Deny from all\nOptions -Indexes\n<FilesMatch \"\\.(php|phtml|php5)$\">\nDeny from all\n</FilesMatch>\n";
    // Créer OU remplir si le fichier est vide (0 B dans le gestionnaire de fichiers)
    if (!is_file($htaccess) || filesize($htaccess) === 0) {
        @file_put_contents($htaccess, $htBody);
    }
    return $dir;
}

/**
 * Transforme "Tayler Lundvall" → "Tayler_Lundvall" (safe filesystem)
 */
function slugifyCandidatFolderName($nomComplet)
{
    $name = trim((string) $nomComplet);
    if ($name === '') {
        return 'Candidat';
    }

    // Enlever les accents
    if (function_exists('iconv')) {
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name);
        if ($converted !== false) {
            $name = $converted;
        }
    }

    $name = preg_replace('/[^a-zA-Z0-9]+/', '_', $name);
    $name = preg_replace('/_+/', '_', $name);
    $name = trim($name, '_');

    return $name !== '' ? $name : 'Candidat';
}

/**
 * Valide / normalise le n° dossier B-XXX-XXX
 */
function normalizeDossierNumber($dossierNumber)
{
    $safe = strtoupper(preg_replace('/[^A-Z0-9\-]/', '', (string) $dossierNumber));
    if (!preg_match('/^B-\d{3}-\d{3}$/', $safe)) {
        return '';
    }
    return $safe;
}

/**
 * Crée le dossier candidat, déplace la photo, écrit donnees_candidat.json
 *
 * @return array{ok:bool,folder?:string,photo?:string,json?:string,error?:string}
 */
function archiveCandidatureComplete($rootDir, array $data, $dossierNumber, $photoPath = '', $pdfPath = '')
{
    $base = candidaturesArchiveDir($rootDir);
    if ($base === null) {
        return ['ok' => false, 'error' => 'Impossible de créer le dossier candidatures/'];
    }

    $dossier = normalizeDossierNumber($dossierNumber);
    if ($dossier === '') {
        return ['ok' => false, 'error' => 'Numéro de dossier invalide'];
    }

    // 1) Nom du sous-dossier : Nom_Prenom_B-XXX-XXX
    $personSlug = slugifyCandidatFolderName($data['nom_complet'] ?? 'Candidat');
    $folderName = $personSlug . '_' . $dossier;
    $folderPath = $base . DIRECTORY_SEPARATOR . $folderName;

    if (!is_dir($folderPath)) {
        if (!@mkdir($folderPath, 0755, true) && !is_dir($folderPath)) {
            return ['ok' => false, 'error' => 'Impossible de créer le dossier candidat'];
        }
    }

    // Protection anti-exécution PHP dans le dossier candidat
    $localHt = $folderPath . DIRECTORY_SEPARATOR . '.htaccess';
    if (!is_file($localHt)) {
        @file_put_contents($localHt, "Deny from all\nOptions -Indexes\n");
    }

    // 2) Photo → B-XXX-XXX.jpg|png dans le dossier candidat
    $finalPhotoName = '';
    $finalPhotoPath = '';
    if ($photoPath && is_file($photoPath)) {
        $ext = strtolower(pathinfo($photoPath, PATHINFO_EXTENSION));
        if ($ext === 'jpeg') {
            $ext = 'jpg';
        }
        // Sécurité : extensions images uniquement
        if (!in_array($ext, ['jpg', 'png'], true)) {
            $ext = 'jpg';
        }

        $finalPhotoName = $dossier . '.' . $ext;
        $finalPhotoPath = $folderPath . DIRECTORY_SEPARATOR . $finalPhotoName;

        // Toujours copier (plus fiable que rename entre dossiers sur Hostinger).
        // Ne JAMAIS abandonner l'archive si la photo échoue : dossier + JSON d'abord.
        $same = false;
        $rpSrc = @realpath($photoPath);
        $rpDst = is_file($finalPhotoPath) ? @realpath($finalPhotoPath) : false;
        if ($rpSrc && $rpDst && $rpSrc === $rpDst) {
            $same = true;
        }
        if (!$same) {
            if (is_file($finalPhotoPath)) {
                @unlink($finalPhotoPath);
            }
            $moved = @copy($photoPath, $finalPhotoPath);
            if ($moved) {
                // Supprimer la copie uploads/ seulement si la copie a réussi
                if (@realpath($photoPath) !== @realpath($finalPhotoPath)) {
                    @unlink($photoPath);
                }
            } else {
                // Garder la photo dans uploads/ ; l'archive continue quand même
                $finalPhotoPath = $photoPath;
                $finalPhotoName = basename($photoPath);
            }
        } else {
            $finalPhotoPath = $photoPath;
            $finalPhotoName = basename($photoPath);
        }
    }

    // 3) donnees_candidat.json (champs demandés + métadonnées utiles)
    $now = new DateTime('now', new DateTimeZone('Africa/Kinshasa'));
    $record = [
        'Nom Complet'     => (string) ($data['nom_complet'] ?? ''),
        'E-Mail'          => (string) ($data['email'] ?? ''),
        'Téléphone'       => (string) ($data['telephone'] ?? ''),
        'Programme'       => (string) ($data['programme'] ?? ''),
        'Filière'         => (string) ($data['filiere'] ?? ''),
        'Pourcentage (%)' => (string) ($data['pourcentage'] ?? ''),
        'Photo'           => $finalPhotoName,
        'N° Dossier'      => $dossier,
        // Métadonnées internes
        '_meta' => [
            'dossier_folder'   => $folderName,
            'date_soumission'  => $now->format('d/m/Y'),
            'heure_soumission' => $now->format('H:i:s'),
            'submitted_at'     => $now->format('c'),
            'code_pays'        => (string) ($data['code_pays'] ?? ''),
            'pdf_fichier'      => $pdfPath ? basename((string) $pdfPath) : '',
        ],
    ];

    $jsonPath = $folderPath . DIRECTORY_SEPARATOR . 'donnees_candidat.json';
    $okJson = (bool) @file_put_contents(
        $jsonPath,
        json_encode($record, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
        LOCK_EX
    );
    if (!$okJson) {
        return ['ok' => false, 'error' => 'Impossible d\'écrire donnees_candidat.json'];
    }

    /* public_html/formulaire-bourse → public_html/includes */
    foreach ([
        dirname(__DIR__) . '/includes/PfSmsBlocContacts.php',
        dirname(__DIR__) . '/../includes/PfSmsBlocContacts.php',
    ] as $smsLib) {
        if (is_file($smsLib)) {
            require_once $smsLib;
            if (class_exists('PfSmsBlocContacts', false)) {
                PfSmsBlocContacts::captureContact(
                    (string) ($data['nom_complet'] ?? ''),
                    (string) ($data['telephone'] ?? ''),
                    (string) $dossier,
                    'Bourse'
                );
            }
            break;
        }
    }

    // Registre CSV global (optionnel, pour Excel)
    $csvPath = $base . DIRECTORY_SEPARATOR . 'registre.csv';
    $csvHeaders = [
        'N° Dossier', 'Nom Complet', 'E-Mail', 'Téléphone',
        'Programme', 'Filière', 'Pourcentage (%)', 'Photo', 'Dossier', 'Date',
    ];
    $needHeader = !is_file($csvPath) || filesize($csvPath) === 0;
    $fp = @fopen($csvPath, 'ab');
    if ($fp) {
        if (flock($fp, LOCK_EX)) {
            if ($needHeader) {
                fwrite($fp, "\xEF\xBB\xBF");
                fputcsv($fp, $csvHeaders, ';');
            }
            fputcsv($fp, [
                $dossier,
                $record['Nom Complet'],
                $record['E-Mail'],
                $record['Téléphone'],
                $record['Programme'],
                $record['Filière'],
                $record['Pourcentage (%)'],
                $finalPhotoName,
                $folderName,
                $now->format('d/m/Y H:i'),
            ], ';');
            flock($fp, LOCK_UN);
        }
        fclose($fp);
    }

    return [
        'ok'     => true,
        'folder' => $folderPath,
        'photo'  => $finalPhotoPath !== '' ? $finalPhotoPath : $photoPath,
        'json'   => $jsonPath,
    ];
}
