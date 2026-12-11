<?php
// Version 1.2
// Kontoeinstellungen: Farbenblind-Modus und Vorlesen. Die Tabelle legt die Funktion beim ersten Zugriff selbst an,
// es ist kein SQL-Schritt auf dem Server nötig. "gefragt" merkt, ob die Abfrage nach dem Anmelden schon kam.
require_once __DIR__ . '/db.php';

function prefs_schema(): void {
    static $fertig = false;
    if ($fertig) return;
    db()->exec('CREATE TABLE IF NOT EXISTS kr_user_prefs (
        user_key VARCHAR(64) NOT NULL PRIMARY KEY,
        farbenblind TINYINT(1) NOT NULL DEFAULT 0,
        vorlesen TINYINT(1) NOT NULL DEFAULT 0,
        gefragt TINYINT(1) NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $fertig = true;
}

// Einstellungen eines Kontos. Ohne Eintrag gelten die Standardwerte (alles aus, noch nicht gefragt).
function prefs_get(string $userKey): array {
    prefs_schema();
    $st = db()->prepare('SELECT farbenblind, vorlesen, gefragt FROM kr_user_prefs WHERE user_key = ?');
    $st->execute([$userKey]);
    $r = $st->fetch();
    return [
        'farbenblind' => (bool)($r['farbenblind'] ?? false),
        'vorlesen' => (bool)($r['vorlesen'] ?? false),
        'gefragt' => (bool)($r['gefragt'] ?? false),
    ];
}

// CSRF-Token für die Einstellungsformulare (Sitzung)
function prefs_csrf(): string {
    if (empty($_SESSION['prefs_csrf'])) $_SESSION['prefs_csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['prefs_csrf'];
}

// Speichert beide Schalter und markiert die Abfrage als beantwortet.
function prefs_set(string $userKey, bool $farbenblind, bool $vorlesen): void {
    prefs_schema();
    db()->prepare('INSERT INTO kr_user_prefs (user_key, farbenblind, vorlesen, gefragt) VALUES (?, ?, ?, 1)
        ON DUPLICATE KEY UPDATE farbenblind = VALUES(farbenblind), vorlesen = VALUES(vorlesen), gefragt = 1')
        ->execute([$userKey, $farbenblind ? 1 : 0, $vorlesen ? 1 : 0]);
}

// Script-Tag für jede Seite: gibt die Einstellungen des angemeldeten Kontos an js/prefs.js weiter.
// Gäste und nicht angemeldete Besucher bekommen alles aus.
function prefs_script_tag(): string {
    $u = $_SESSION['discord_user'] ?? null;
    $gast = function_exists('is_guest') ? is_guest() : true;
    $p = ($u && !$gast) ? prefs_get((string)$u['id']) : ['farbenblind' => false, 'vorlesen' => false, 'gefragt' => false];
    return '<script>window.KR_PREFS=' . json_encode(['farbenblind' => $p['farbenblind'], 'vorlesen' => $p['vorlesen']]) . ';</script>'
        . '<link rel="stylesheet" href="/css/prefs.css">'
        . '<script src="/js/prefs.js"></script>';
}
