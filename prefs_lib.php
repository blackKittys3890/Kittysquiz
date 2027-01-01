<?php
// Version 1.3
// Kontoeinstellungen: Farbenblind-Modus, Vorlesen und Board-Größe. Die Tabelle legt die Funktion beim ersten Zugriff selbst an,
// es ist kein SQL-Schritt auf dem Server nötig. "gefragt" merkt, ob die Abfrage nach dem Anmelden schon kam.
require_once __DIR__ . '/db.php';

function prefs_schema(): void {
    static $fertig = false;
    if ($fertig) return;
    db()->exec("CREATE TABLE IF NOT EXISTS kr_user_prefs (
        user_key VARCHAR(64) NOT NULL PRIMARY KEY,
        farbenblind TINYINT(1) NOT NULL DEFAULT 0,
        vorlesen TINYINT(1) NOT NULL DEFAULT 0,
        board_size VARCHAR(12) NOT NULL DEFAULT 'auto',
        gefragt TINYINT(1) NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $st = db()->query("SHOW COLUMNS FROM kr_user_prefs LIKE 'board_size'");
    if (!$st->fetch()) {
        db()->exec("ALTER TABLE kr_user_prefs ADD COLUMN board_size VARCHAR(12) NOT NULL DEFAULT 'auto'");
    }
    $fertig = true;
}

// Einstellungen eines Kontos. Ohne Eintrag gelten die Standardwerte.
function prefs_get(string $userKey): array {
    prefs_schema();
    $st = db()->prepare('SELECT farbenblind, vorlesen, board_size, gefragt FROM kr_user_prefs WHERE user_key = ?');
    $st->execute([$userKey]);
    $r = $st->fetch();
    return [
        'farbenblind' => (bool)($r['farbenblind'] ?? false),
        'vorlesen' => (bool)($r['vorlesen'] ?? false),
        'board_size' => in_array($r['board_size'] ?? 'auto', ['auto', 'compact', 'large'], true)
            ? ($r['board_size'] ?? 'auto')
            : 'auto',
        'gefragt' => (bool)($r['gefragt'] ?? false),
    ];
}

// CSRF-Token für die Einstellungsformulare (Sitzung)
function prefs_csrf(): string {
    if (empty($_SESSION['prefs_csrf'])) $_SESSION['prefs_csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['prefs_csrf'];
}

// Speichert die Einstellungen und markiert die Abfrage als beantwortet.
function prefs_set(string $userKey, bool $farbenblind, bool $vorlesen, string $boardSize): void {
    if (!in_array($boardSize, ['auto', 'compact', 'large'], true)) {
        throw new InvalidArgumentException('Ungültige Board-Größe.');
    }
    prefs_schema();
    db()->prepare('INSERT INTO kr_user_prefs (user_key, farbenblind, vorlesen, board_size, gefragt) VALUES (?, ?, ?, ?, 1)
        ON DUPLICATE KEY UPDATE farbenblind = VALUES(farbenblind), vorlesen = VALUES(vorlesen), board_size = VALUES(board_size), gefragt = 1')
        ->execute([$userKey, $farbenblind ? 1 : 0, $vorlesen ? 1 : 0, $boardSize]);
}

// Script-Tag für jede Seite: gibt die Einstellungen des angemeldeten Kontos an js/prefs.js weiter.
// Gäste und nicht angemeldete Besucher bekommen alles aus.
function prefs_script_tag(): string {
    $u = $_SESSION['discord_user'] ?? null;
    $gast = function_exists('is_guest') ? is_guest() : true;
    $p = ($u && !$gast) ? prefs_get((string)$u['id']) : ['farbenblind' => false, 'vorlesen' => false, 'board_size' => 'auto', 'gefragt' => false];
    return '<script>window.KR_PREFS=' . json_encode(['farbenblind' => $p['farbenblind'], 'vorlesen' => $p['vorlesen'], 'board_size' => $p['board_size']]) . ';</script>'
        . '<link rel="stylesheet" href="/css/prefs.css">'
        . '<script src="/js/prefs.js?v=2"></script>';
}
