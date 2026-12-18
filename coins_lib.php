<?php
// Version 1.0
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

// Shop-Artikel: Preis in Coins. Nur Artikel, die auch angezeigt werden, stehen hier.
const SHOP_ARTIKEL = [
    'farbe2' => ['name' => 'Zweite Profilfarbe', 'preis' => 200, 'beschreibung' => 'Den Verlauf deines Profils mit einer zweiten Farbe gestalten'],
];
