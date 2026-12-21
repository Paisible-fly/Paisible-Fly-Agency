<?php
/**
 * Ouvre une page interne dans la coquille du site (/slug) au lieu du .php brut.
 */
function pfOpenInSiteShell(string $slug): void
{
    $slug = strtolower((string) preg_replace('/[^a-z0-9\-]/', '', $slug));
    if ($slug === '') {
        return;
    }
    $pfAgent = strtoupper(trim((string) ($_GET['agent'] ?? '')));
    if (preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $pfAgent)) {
        return;
    }
    $qs = $_GET;
    unset($qs['from']);
    $url = '/' . $slug;
    if ($qs !== array()) {
        $url .= '?' . http_build_query($qs);
    }
    header('Location: ' . $url, true, 302);
    exit;
}
