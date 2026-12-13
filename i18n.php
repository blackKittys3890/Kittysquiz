<?php
// Version 1.3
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

// Sprach-Dropdown: wächst mit den Sprachen in KR_SPRACHEN. Das Aussehen steckt direkt dabei,
// damit jede Seite es ohne eigene CSS-Datei bekommt. Das <style> wird nur einmal pro Seite ausgegeben.
function kr_sprach_umschalter(): string {
    static $stil_da = false;
    $aktuell = kr_lang();
    $namen = ['de' => 'Deutsch', 'en' => 'English'];
    $optionen = '';
    foreach (KR_SPRACHEN as $code) {
        $url = '?' . http_build_query(array_merge($_GET, ['lang' => $code]));
        $optionen .= '<option value="' . htmlspecialchars($url) . '"' . ($code === $aktuell ? ' selected' : '') . '>'
            . htmlspecialchars($namen[$code] ?? strtoupper($code)) . '</option>';
    }
    $stil = '';
    if (!$stil_da) {
        $stil_da = true;
        $pfeil = "url(\"data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8'%3E"
               . "%3Cpath d='M1 1l5 5 5-5' stroke='%23ffd23f' stroke-width='2' fill='none' stroke-linecap='round'/%3E%3C/svg%3E\")";
        $stil = '<style>'
            . '.kr-sprache{appearance:none;-webkit-appearance:none;-moz-appearance:none;'
            . 'font:600 14px/1.2 system-ui,-apple-system,"Segoe UI",sans-serif;color:#fff;'
            . 'background:rgba(255,255,255,.08) ' . $pfeil . ' no-repeat right 12px center/12px 8px;'
            . 'border:1px solid rgba(255,210,63,.55);border-radius:999px;'
            . 'padding:7px 34px 7px 16px;min-width:120px;cursor:pointer;'
            . 'box-shadow:0 2px 10px rgba(0,0,0,.25);transition:background-color .2s,border-color .2s,box-shadow .2s;}'
            . '.kr-sprache:hover{background-color:rgba(255,255,255,.16);border-color:#ffd23f;'
            . 'box-shadow:0 4px 14px rgba(255,210,63,.18);}'
            . '.kr-sprache:focus{outline:none;}'
            . '.kr-sprache:focus-visible{outline:3px solid #9ff0ff;outline-offset:2px;}'
            . '.kr-sprache option{background:#2c1046;color:#fff;font-weight:500;}'
            . '</style>';
    }
    return $stil . '<select class="kr-sprache" aria-label="Sprache" title="Sprache / Language" onchange="location.href=this.value">' . $optionen . '</select>';
}

// Version 1.3
