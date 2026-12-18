<?php
// Version 1.3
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
    ks_pwa_head();
}

// Installierbare Web-App: Manifest, Symbole und Service Worker (Registrierung nur, wenn der Browser ihn kennt)
function ks_pwa_head(): void {
    require_once __DIR__ . '/tz_lib.php';
    echo kr_tz_script();
    echo '<link rel="manifest" href="/manifest.json">' . "\n"
        . '<link rel="apple-touch-icon" href="/img/pwa/apple-touch-icon.png">' . "\n"
        . '<meta name="theme-color" content="#2c1046">' . "\n"
        . '<script>if("serviceWorker" in navigator){navigator.serviceWorker.register("/sw.js");}</script>' . "\n";
    echo '<script src="/js/zurueck_oben.js?v=1" defer></script>' . "\n";
}

// Antwortet mit echtem 404-Statuscode. $html ist fest vorgegebenes HTML (keine Nutzereingaben).
function ks_not_found(string $html): void {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    echo $html;
    exit;
}
