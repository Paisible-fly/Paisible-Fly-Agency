<?php
/**
 * Téléchargement PDF rendez-vous.
 * Le QR encode https://paisiblefly.com/checking?code=RDV-XXX-XXX
 */
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

require_once __DIR__ . '/includes/PfRdvPdf.php';

PfRdvPdf::streamDownload((string) ($_GET['code'] ?? $_GET['c'] ?? ''));
