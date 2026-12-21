<?php
/**
 * Ancienne URL QR rendez-vous → page unique checking.php
 */
declare(strict_types=1);

$code = strtoupper(preg_replace('/[^A-Z0-9\-]/', '', (string) ($_GET['code'] ?? $_POST['code'] ?? '')) ?? '');
if (preg_match('/^RDV(\d{6})$/', preg_replace('/[^A-Z0-9]/', '', $code) ?? '', $m)) {
    $code = 'RDV-' . substr($m[1], 0, 3) . '-' . substr($m[1], 3, 3);
}
$target = 'https://paisiblefly.com/checking-scan';
if ($code !== '') {
    $target .= '?code=' . rawurlencode($code);
}
header('Cache-Control: no-store');
header('Location: ' . $target, true, 301);
exit;
