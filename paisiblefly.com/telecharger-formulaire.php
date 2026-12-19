<?php
// ============================================================
//  PAISIBLE FLY – telecharger-formulaire.php
//  Ce fichier sert uniquement à forcer le téléchargement du
//  formulaire PDF. Il doit être dans le même dossier que
//  formulaire-grands-parents.pdf
// ============================================================

$fichier = __DIR__ . '/formulaire-grands-parents.pdf';
$nomFichier = 'Formulaire_Grands_Parents_Paisible_Fly.pdf';

if (!file_exists($fichier)) {
    http_response_code(404);
    echo 'Fichier introuvable.';
    exit;
}

header('Content-Description: File Transfer');
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $nomFichier . '"');
header('Content-Transfer-Encoding: binary');
header('Expires: 0');
header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
header('Pragma: public');
header('Content-Length: ' . filesize($fichier));
ob_clean();
flush();
readfile($fichier);
exit;
