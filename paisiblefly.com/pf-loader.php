<?php
/**
 * Loader : avion + texte fixes, 3 arcs (bleu / jaune / rouge) en rotation, écarts égaux.
 */
function pf_loader_plane_svg(): string
{
    $file = dirname(__DIR__) . '/assets/pf-loader/logo-core.png';
    $src = '/assets/pf-loader/logo-core.png';
    if (is_file($file) && is_readable($file)) {
        $bin = (string) @file_get_contents($file);
        if ($bin !== '') {
            $src = 'data:image/png;base64,' . base64_encode($bin);
        }
    }
    return '<img class="pf-ld-core" src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '" alt="Paisible Fly" width="280" height="280">';
}

function pf_loader_arcs_svg(): string
{
    return '<svg class="pf-ld-spin" viewBox="0 0 200 200" aria-hidden="true">'
        . '<g fill="none" stroke-linecap="round" stroke-width="4">'
        . '<path d="M 34 56 A 82 82 0 0 1 120 22" stroke="#1A56D6"/>'
        . '<path d="M 175 67 A 82 82 0 0 1 159 155" stroke="#F5C400"/>'
        . '<path d="M 97 182 A 82 82 0 0 1 24 124" stroke="#E10613"/>'
        . '</g></svg>';
}

function pf_loader_markup(array $opts = array()): string
{
    $overlay = !array_key_exists('overlay', $opts) || !empty($opts['overlay']);
    $text = trim((string) ($opts['text'] ?? 'Chargement…'));
    $id = htmlspecialchars(trim((string) ($opts['id'] ?? 'pf-loader')), ENT_QUOTES, 'UTF-8');
    $msg = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    $html = $overlay
        ? '<div class="pf-ld-overlay" id="' . $id . '" role="status" aria-live="polite" aria-label="' . $msg . '">'
        : '<div class="pf-ld-inline" id="' . $id . '" role="status" aria-label="' . $msg . '">';
    $html .= '<div class="pf-ld">' . pf_loader_arcs_svg() . pf_loader_plane_svg() . '</div>';
    if ($text !== '') {
        $html .= '<p class="pf-ld-text">' . $msg . '</p>';
    }
    return $html . '</div>';
}

function pf_loader_css(): string
{
    return '.pf-ld-overlay{position:fixed;inset:0;z-index:99999;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:18px;background:rgba(11,61,110,.58)}'
        . '.pf-ld-inline{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:14px;padding:28px 20px}'
        . '.pf-ld{position:relative;width:min(70vw,280px);height:min(70vw,280px);aspect-ratio:1/1}'
        . '.pf-ld-spin,.pf-ld-core{position:absolute;inset:0;width:100%;height:100%;pointer-events:none}'
        . '.pf-ld-spin{display:block;overflow:visible;animation:pf-ld-spin 2.2s linear infinite;transform-origin:50% 50%}'
        . '.pf-ld-core{z-index:2;object-fit:contain;display:block}'
        . '.pf-ld-text{margin:0;font-family:Segoe UI,Arial,sans-serif;font-weight:700;font-size:15px;letter-spacing:.04em;color:#fff}'
        . '.pf-ld-inline .pf-ld-text{color:#0b3d6e}'
        . '@keyframes pf-ld-spin{from{transform:rotate(0deg)}to{transform:rotate(360deg)}}'
        . '@media (prefers-reduced-motion:reduce){.pf-ld-spin{animation:none}}';
}
