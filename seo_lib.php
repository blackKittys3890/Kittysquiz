<?php
// Version 1.0
// SEO-Hilfen: kanonischer Link pro öffentlicher Seite und ein echtes 404 für nicht vorhandene Räume.
const KS_BASE_URL = 'https://kittysquiz.app';

// Kanonische Adresse ohne Query-Parameter. /index.php wird zur Startseite "/" zusammengefasst.
function ks_canonical_url(): string {
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if ($path === '/index.php') {
        $path = '/';
    }
    return KS_BASE_URL . $path;
}

// Gibt den Canonical-Link aus. Im <head> aufrufen.
function ks_seo_head(): void {
    echo '<link rel="canonical" href="' . htmlspecialchars(ks_canonical_url(), ENT_QUOTES, 'UTF-8') . '">' . "\n";
}

// Antwortet mit echtem 404-Statuscode. $html ist fest vorgegebenes HTML (keine Nutzereingaben).
function ks_not_found(string $html): void {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    echo $html;
    exit;
}
