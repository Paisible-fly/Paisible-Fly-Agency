<?php
/**
 * Entrée QR : même page que checking.php, avec mode scan (5 s, sans fermer).
 */
declare(strict_types=1);

$_GET['scan'] = '1';
require __DIR__ . '/checking.php';
