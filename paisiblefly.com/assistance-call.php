<?php
/**
 * Accès court à l’appel Keyna.
 * /assistance-call charge l’assistance et lance directement l’appel vocal.
 */
declare(strict_types=1);

$_GET['direct_call'] = '1';
require __DIR__ . '/assistance.php';
