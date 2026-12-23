<?php
// Version 1.0
// Tester: Rolle mit eigenem Badge. Tester können alle Modi testen, auch ausgeschaltete.
// Unveröffentlichte Modi (mit Termin in mode_release_lib.php) dürfen Tester nur, wenn der Admin das erlaubt.

function kr_setting_lesen(string $k, string $default = ''): string
{
    try {
        $st = db()->prepare('SELECT v FROM kr_settings WHERE k = ?');
        $st->execute([$k]);
        $v = $st->fetchColumn();
        return $v === false ? $default : (string)$v;
    } catch (Throwable $e) {
        return $default;
    }
}

function kr_setting_schreiben(string $k, string $v): void
{
    db()->exec("CREATE TABLE IF NOT EXISTS kr_settings (k VARCHAR(64) NOT NULL PRIMARY KEY, v VARCHAR(255) NOT NULL) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    db()->prepare('INSERT INTO kr_settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)')->execute([$k, $v]);
}

function kr_ist_tester(string $userKey): bool
{
    if ($userKey === '') return false;
    $st = db()->prepare("SELECT 1 FROM kr_roles WHERE user_key = ? AND role = 'tester'");
    $st->execute([$userKey]);
    return (bool)$st->fetchColumn();
}

function kr_tester_darf_unveroeffentlicht(): bool
{
    return kr_setting_lesen('tester_unveroeffentlicht') === '1';
}

// Hat der Admin diesen Modus für Tester freigegeben? (Einstellung tester_mode_<key> = 1)
function kr_tester_darf_modus(string $modeKey): bool
{
    return kr_setting_lesen('tester_mode_' . $modeKey) === '1';
}

// Darf dieser Nutzer Modi mit Veröffentlichungstermin schon vorab spielen?
// Mit $modeKey nur für genau diesen Modus. Tester brauchen dafür die Freigabe des Modus.
function mode_vorab_erlaubt(string $modeKey = ''): bool
{
    if (auth_is_admin()) return true;
    $key = (string)($_SESSION['discord_user']['id'] ?? '');
    if (!kr_ist_tester($key) || !kr_tester_darf_unveroeffentlicht()) return false;
    return $modeKey === '' || kr_tester_darf_modus($modeKey);
}
