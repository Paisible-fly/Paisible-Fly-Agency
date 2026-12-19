<?php
/**
 * Diagnostic archivage candidatures — à supprimer après usage
 * URL : https://paisiblefly.com/check-archive-pf.php?key=PF_CHECK_2026
 */
header('Content-Type: text/plain; charset=utf-8');

$key = (string) ($_GET['key'] ?? '');
if ($key !== 'PF_CHECK_2026') {
    http_response_code(403);
    echo "Clé invalide.\n";
    exit;
}

$root = __DIR__;
echo "=== DIAGNOSTIC ARCHIVE PAISIBLE FLY ===\n";
echo 'Date : ' . date('c') . "\n";
echo 'Root : ' . $root . "\n\n";

$formFile = $root . '/formulaire-bourse.php';
$archiveFile = $root . '/includes/CandidatureArchive.php';

echo "1) formulaire-bourse.php\n";
if (!is_file($formFile)) {
    echo "   MANQUANT\n";
} else {
    $src = (string) file_get_contents($formFile);
    echo '   taille = ' . filesize($formFile) . " octets\n";
    echo '   modifié = ' . date('c', filemtime($formFile)) . "\n";
    echo '   contient archiveCandidatureComplete = ' . (strpos($src, 'archiveCandidatureComplete') !== false ? 'OUI' : 'NON ← PROBLÈME') . "\n";
    echo '   contient CandidatureArchive.php = ' . (strpos($src, 'CandidatureArchive.php') !== false ? 'OUI' : 'NON ← PROBLÈME') . "\n";
    echo '   contient pf-version archive = ' . (
        (strpos($src, 'archive-2026-07-13') !== false || strpos($src, 'archive-2026-07-12') !== false)
            ? 'OUI'
            : 'NON ← ancien fichier'
    ) . "\n";
    echo '   contient _last_submit_hit = ' . (strpos($src, '_last_submit_hit') !== false ? 'OUI' : 'NON') . "\n";
}

echo "\n2) includes/CandidatureArchive.php\n";
if (!is_file($archiveFile)) {
    echo "   MANQUANT ← uploadez ce fichier\n";
} else {
    echo '   taille = ' . filesize($archiveFile) . " octets\n";
    echo '   modifié = ' . date('c', filemtime($archiveFile)) . "\n";
    require_once $archiveFile;
    echo "   chargé OK\n";
}

echo "\n3) Dossiers\n";
foreach (['Candidatures', 'candidatures', 'generated', 'uploads'] as $name) {
    $p = $root . '/' . $name;
    if (is_dir($p)) {
        $writable = is_writable($p) ? 'écriture OK' : 'PAS ÉCRITURE ← PROBLÈME';
        $count = count(array_diff(scandir($p) ?: [], ['.', '..']));
        echo "   $name/ EXISTE ($writable, $count éléments)\n";
    } else {
        echo "   $name/ ABSENT\n";
    }
}

echo "\n4) Test création dossier\n";
if (function_exists('archiveCandidatureComplete')) {
    $test = archiveCandidatureComplete(
        $root,
        [
            'nom_complet' => 'Test Diagnostic',
            'email'       => 'test@example.com',
            'telephone'   => '+243000000000',
            'programme'   => 'Test',
            'filiere'     => 'N/A',
            'pourcentage' => '0',
        ],
        'B-000-000',
        '',
        ''
    );
    echo '   ok=' . (!empty($test['ok']) ? '1' : '0') . "\n";
    echo '   folder=' . ($test['folder'] ?? '') . "\n";
    echo '   error=' . ($test['error'] ?? '') . "\n";
    if (!empty($test['folder']) && is_dir($test['folder'])) {
        echo "   → Le dossier Test_Diagnostic_B-000-000 a été créé. Vous pouvez le supprimer.\n";
    }
} else {
    echo "   Fonction archiveCandidatureComplete introuvable.\n";
}

echo "\n5) Contenu de Candidatures/\n";
$candDir = is_dir($root . '/Candidatures') ? ($root . '/Candidatures') : ($root . '/candidatures');
if (is_dir($candDir)) {
    $items = array_values(array_diff(scandir($candDir) ?: [], ['.', '..']));
    if (!$items) {
        echo "   (vide)\n";
    } else {
        foreach ($items as $item) {
            $p = $candDir . '/' . $item;
            $type = is_dir($p) ? 'DIR ' : 'FILE';
            echo "   [$type] $item\n";
        }
    }
    $hit = $candDir . '/_last_submit_hit.txt';
    if (is_file($hit)) {
        echo "\n--- _last_submit_hit.txt ---\n";
        echo file_get_contents($hit);
    } else {
        echo "\n   Pas de _last_submit_hit.txt → aucun POST formulaire depuis la MAJ\n";
    }
} else {
    echo "   dossier introuvable\n";
}

echo "\n6) Log archive\n";
$log = $root . '/generated/archive-debug.log';
$log2 = $candDir . '/archive-debug.log';
foreach ([$log, $log2] as $logFile) {
    if (is_file($logFile)) {
        echo "--- $logFile ---\n";
        $lines = file($logFile);
        echo implode('', array_slice($lines, -15));
    }
}
if (!is_file($log) && !(isset($candDir) && is_file($candDir . '/archive-debug.log'))) {
    echo "   pas encore de archive-debug.log (aucune soumission avec le nouveau formulaire)\n";
}

echo "\n=== FIN ===\n";
echo "Supprimez ce fichier après diagnostic : check-archive-pf.php\n";
