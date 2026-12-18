<?php
// Version 1.1
// Coins: nur verdienen, nicht kaufbar. Jede Buchung hat einen eindeutigen Schlüssel, damit sie nie doppelt zählt.
require_once __DIR__ . '/db.php';

function coins_tabellen(): void
{
    static $fertig = false;
    if ($fertig) return;
    $fertig = true;
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS kr_coins (user_key VARCHAR(64) NOT NULL PRIMARY KEY, saldo INT NOT NULL DEFAULT 0) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        db()->exec("CREATE TABLE IF NOT EXISTS kr_coin_buchungen (id INT AUTO_INCREMENT PRIMARY KEY, user_key VARCHAR(64) NOT NULL, betrag INT NOT NULL, grund VARCHAR(40) NOT NULL, schluessel VARCHAR(120) NOT NULL UNIQUE, zeit DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY (user_key)) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        db()->exec("CREATE TABLE IF NOT EXISTS kr_pass_besitz (user_key VARCHAR(64) NOT NULL, saison VARCHAR(20) NOT NULL, PRIMARY KEY (user_key, saison)) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        db()->exec("CREATE TABLE IF NOT EXISTS kr_ausruestung (user_key VARCHAR(64) NOT NULL, typ VARCHAR(20) NOT NULL, artikel VARCHAR(40) NOT NULL, PRIMARY KEY (user_key, typ)) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        db()->exec("CREATE TABLE IF NOT EXISTS kr_shop_kaeufe (user_key VARCHAR(64) NOT NULL, artikel VARCHAR(40) NOT NULL, zeit DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (user_key, artikel)) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $e) {
    }
}

function coins_stand(string $userKey): int
{
    coins_tabellen();
    try {
        $st = db()->prepare('SELECT saldo FROM kr_coins WHERE user_key = ?');
        $st->execute([$userKey]);
        return (int)($st->fetchColumn() ?: 0);
    } catch (Throwable $e) {
        return 0;
    }
}

// Gutschrift (betrag > 0) oder Abbuchung (betrag < 0). Gibt false zurück, wenn schon gebucht oder nicht genug Coins da sind.
function coins_buchen(string $userKey, int $betrag, string $grund, string $schluessel): bool
{
    coins_tabellen();
    if ($betrag === 0 || $userKey === '' || $schluessel === '') return false;
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO kr_coins (user_key, saldo) VALUES (?, 0) ON DUPLICATE KEY UPDATE saldo = saldo')->execute([$userKey]);
        $sperre = $pdo->prepare('SELECT saldo FROM kr_coins WHERE user_key = ? FOR UPDATE');
        $sperre->execute([$userKey]);
        $saldo = (int)$sperre->fetchColumn();
        if ($betrag < 0 && $saldo + $betrag < 0) {
            $pdo->rollBack();
            return false;
        }
        $ins = $pdo->prepare('INSERT IGNORE INTO kr_coin_buchungen (user_key, betrag, grund, schluessel) VALUES (?, ?, ?, ?)');
        $ins->execute([$userKey, $betrag, $grund, $schluessel]);
        if ($ins->rowCount() !== 1) {
            $pdo->rollBack();
            return false;
        }
        $pdo->prepare('UPDATE kr_coins SET saldo = saldo + ? WHERE user_key = ?')->execute([$betrag, $userKey]);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return false;
    }
}

function coins_hat_artikel(string $userKey, string $artikel): bool
{
    coins_tabellen();
    try {
        $st = db()->prepare('SELECT 1 FROM kr_shop_kaeufe WHERE user_key = ? AND artikel = ?');
        $st->execute([$userKey, $artikel]);
        return (bool)$st->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

// Shop-Artikel: Preis in Coins. Rahmen und Titel werden im Profil angezeigt, sobald sie ausgerüstet sind.
const SHOP_ARTIKEL = [
    'farbe2' => ['name' => 'Zweite Profilfarbe', 'preis' => 200, 'typ' => 'farbe', 'beschreibung' => 'Den Verlauf deines Profils mit einer zweiten Farbe gestalten'],
    'rahmen_gold' => ['name' => 'Goldener Rahmen', 'preis' => 150, 'typ' => 'rahmen', 'beschreibung' => 'Ein goldener Ring um dein Profilbild'],
    'titel_dj' => ['name' => 'Titel „DJ“', 'preis' => 100, 'typ' => 'titel', 'beschreibung' => 'Zeigt „DJ“ unter deinem Namen'],
];
const TITEL_TEXT = ['titel_dj' => 'DJ'];

// Battle Pass: Saison mit Stufen. Eine Stufe je 100 in der Saison verdiente Coins, bis Stufe 10.
const PASS_SAISON = '2027-01';
const PASS_START = '2027-01-01 00:00:00';
const PASS_PREIS = 500;
const PASS_SCHRITT = 100;
const PASS_STUFEN = 10;

function pass_besitzt(string $userKey): bool
{
    coins_tabellen();
    try {
        $st = db()->prepare('SELECT 1 FROM kr_pass_besitz WHERE user_key = ? AND saison = ?');
        $st->execute([$userKey, PASS_SAISON]);
        return (bool)$st->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

function pass_stufe(string $userKey): int
{
    coins_tabellen();
    try {
        // Verdiente Coins zählen, Pass-Belohnungen selbst nicht
        $st = db()->prepare("SELECT COALESCE(SUM(betrag), 0) FROM kr_coin_buchungen WHERE user_key = ? AND betrag > 0 AND grund <> 'pass' AND zeit >= ?");
        $st->execute([$userKey, PASS_START]);
        return min(PASS_STUFEN, intdiv((int)$st->fetchColumn(), PASS_SCHRITT));
    } catch (Throwable $e) {
        return 0;
    }
}

// Belohnungen für erreichte Stufen gutschreiben (jede Stufe nur einmal, dank Schlüssel)
function pass_stufen_abholen(string $userKey): void
{
    $stufe = pass_stufe($userKey);
    $besitzt = pass_besitzt($userKey);
    for ($l = 1; $l <= $stufe; $l++) {
        coins_buchen($userKey, 20, 'pass', 'pass:frei:' . PASS_SAISON . ':' . $l . ':' . $userKey);
        if ($besitzt) {
            coins_buchen($userKey, 40, 'pass', 'pass:plus:' . PASS_SAISON . ':' . $l . ':' . $userKey);
            if ($l === 5 || $l === 10) {
                $artikel = $l === 5 ? 'rahmen_gold' : 'titel_dj';
                try {
                    db()->prepare('INSERT IGNORE INTO kr_shop_kaeufe (user_key, artikel) VALUES (?, ?)')->execute([$userKey, $artikel]);
                } catch (Throwable $e) {
                }
            }
        }
    }
}

// Ausgerüsteten Artikel je Typ (rahmen, titel) lesen
function ausruestung(string $userKey): array
{
    coins_tabellen();
    $out = [];
    try {
        $st = db()->prepare('SELECT typ, artikel FROM kr_ausruestung WHERE user_key = ?');
        $st->execute([$userKey]);
        foreach ($st->fetchAll() as $r) $out[$r['typ']] = $r['artikel'];
    } catch (Throwable $e) {
    }
    return $out;
}
