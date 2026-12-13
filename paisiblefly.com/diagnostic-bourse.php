<?php
/**
 * Diagnostic rapide — uploadez à la racine : public_html/diagnostic-bourse.php
 * Ouvrez : https://paisiblefly.com/diagnostic-bourse.php
 * SUPPRIMEZ ce fichier après diagnostic.
 */
header('Content-Type: text/plain; charset=utf-8');
echo "=== DIAGNOSTIC BOURSE ===\n";
echo 'PHP: ' . PHP_VERSION . "\n";
echo 'GD: ' . (extension_loaded('gd') ? 'OK' : 'MANQUANT') . "\n";
echo 'mbstring: ' . (extension_loaded('mbstring') ? 'OK' : 'MANQUANT') . "\n";
echo 'openssl: ' . (extension_loaded('openssl') ? 'OK' : 'MANQUANT') . "\n";
echo 'allow_url_fopen: ' . (ini_get('allow_url_fopen') ? 'ON' : 'OFF') . "\n";
echo 'upload_max: ' . ini_get('upload_max_filesize') . "\n";
echo 'post_max: ' . ini_get('post_max_size') . "\n";
echo 'memory: ' . ini_get('memory_limit') . "\n";
echo 'max_exec: ' . ini_get('max_execution_time') . "s\n\n";

$checks = [
    'formulaire-bourse.php' => __DIR__ . '/formulaire-bourse.php',
    'includes/functions.php' => __DIR__ . '/includes/functions.php',
    'includes/PdfGenerator.php' => __DIR__ . '/includes/PdfGenerator.php',
    'vendor/tecnickcom/tcpdf/tcpdf.php' => __DIR__ . '/vendor/tecnickcom/tcpdf/tcpdf.php',
    'phpmailer/PHPMailer.php' => __DIR__ . '/phpmailer/PHPMailer.php',
    'vendor/phpmailer/.../PHPMailer.php' => __DIR__ . '/vendor/phpmailer/phpmailer/src/PHPMailer.php',
    'assets/js/form.js' => __DIR__ . '/assets/js/form.js',
];

foreach ($checks as $label => $path) {
    echo ($label . ': ' . (is_file($path) ? 'OK' : 'ABSENT') . "\n");
}

$uploads = __DIR__ . '/uploads';
$generated = __DIR__ . '/generated';
foreach (['uploads' => $uploads, 'generated' => $generated] as $name => $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $writable = is_dir($dir) && is_writable($dir);
    echo $name . '/: ' . ($writable ? 'OK (écriture)' : 'NON ÉCRITABLE') . "\n";
}

echo "\n--- Test PDF minimal ---\n";
try {
    require_once __DIR__ . '/includes/functions.php';
    require_once __DIR__ . '/includes/PdfGenerator.php';
    $config = [
        'verification_url' => 'https://paisiblefly.com/verification-etudiant',
        'paths' => [
            'root' => __DIR__,
            'uploads' => $uploads,
            'generated' => $generated,
            'assets' => __DIR__ . '/assets/images',
        ],
    ];
    $data = [
        'nom_complet' => 'Diagnostic Test',
        'telephone' => '+243 00 000 0000',
        'email' => 'diagnostic@test.local',
        'date_naissance' => '2000-01-01',
    ];
    $path = (new PdfGenerator($config))->generate($data, null, 'B-000-000');
    echo 'PDF: OK → ' . basename($path) . ' (' . filesize($path) . " octets)\n";
} catch (Throwable $e) {
    echo 'PDF ERREUR: ' . $e->getMessage() . "\n";
    echo 'Fichier: ' . $e->getFile() . ':' . $e->getLine() . "\n";
}

echo "\n=== FIN ===\n";
