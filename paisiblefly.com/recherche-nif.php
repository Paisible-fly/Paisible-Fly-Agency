<?php
/**
 * Ancienne URL QR NIF → page unique checking.php
 */
declare(strict_types=1);

$code = strtoupper(preg_replace('/[^A-Z0-9\-]/', '', (string) ($_GET['code'] ?? $_POST['code'] ?? '')) ?? '');
$target = 'https://paisiblefly.com/checking-scan';
if ($code !== '') {
    $target .= '?code=' . rawurlencode($code);
}
header('Cache-Control: no-store');
header('Location: ' . $target, true, 301);
exit;
