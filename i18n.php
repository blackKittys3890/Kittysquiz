<?php
// Version 1.2
// Sprachen: Deutsch ist die Hauptsprache, weitere Sprachen liegen in lang/<kürzel>.php.
// Verwendung: echo t('schluessel'); mit Platzhaltern t('hallo', ['name' => 'Kitty']).

const KR_SPRACHEN = ['de', 'en'];

function kr_lang(): string {
    static $aktuell = null;
    if ($aktuell !== null) return $aktuell;

    $wahl = $_GET['lang'] ?? ($_COOKIE['kr_lang'] ?? null);
    if (!in_array($wahl, KR_SPRACHEN, true)) {
        // Ohne Auswahl: Browser-Sprache nehmen, sonst Deutsch
        $browser = strtolower(substr($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '', 0, 2));
        $wahl = in_array($browser, KR_SPRACHEN, true) ? $browser : 'de';
    }
    if (isset($_GET['lang']) && in_array($_GET['lang'], KR_SPRACHEN, true) && !headers_sent()) {
        setcookie('kr_lang', $wahl, ['expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Lax']);
    }
    return $aktuell = $wahl;
}

function kr_texte(string $lang): array {
    static $cache = [];
    if (!isset($cache[$lang])) {
        $datei = __DIR__ . '/lang/' . $lang . '.php';
        $cache[$lang] = is_file($datei) ? require $datei : [];
    }
    return $cache[$lang];
}

// Text in der aktuellen Sprache; fehlt er, gilt Deutsch; fehlt auch das, bleibt der Schlüssel stehen
function t(string $schluessel, array $platzhalter = []): string {
    $text = kr_texte(kr_lang())[$schluessel] ?? kr_texte('de')[$schluessel] ?? $schluessel;
    foreach ($platzhalter as $name => $wert) {
        $text = str_replace('{' . $name . '}', (string)$wert, $text);
    }
    return $text;
}

// Alle Texte mit einem Präfix, z. B. für JavaScript
function t_gruppe(string $praefix): array {
    $out = [];
    foreach (kr_texte(kr_lang()) + kr_texte('de') as $k => $v) {
        if (str_starts_with($k, $praefix)) $out[substr($k, strlen($praefix))] = $v;
    }
    return $out;
}

// Sprach-Dropdown: wächst mit den Sprachen in KR_SPRACHEN
function kr_sprach_umschalter(): string {
    $aktuell = kr_lang();
    $namen = ['de' => 'Deutsch', 'en' => 'English'];
    $optionen = '';
    foreach (KR_SPRACHEN as $code) {
        $url = '?' . http_build_query(array_merge($_GET, ['lang' => $code]));
        $optionen .= '<option value="' . htmlspecialchars($url) . '"' . ($code === $aktuell ? ' selected' : '') . '>'
            . htmlspecialchars($namen[$code] ?? strtoupper($code)) . '</option>';
    }
    return '<select class="kr-sprache" aria-label="Sprache" onchange="location.href=this.value">' . $optionen . '</select>';
}
