<?php
// Version 1.0
// Tägliche Spiele: gemeinsamer Speicher und Hilfen für Wordle und Mathe. Eine Zeile pro Nutzer, Spiel und Tag.
require_once dirname(__DIR__) . '/db.php';

function daily_heute(): string
{
    return (new DateTime('now', new DateTimeZone('Europe/Berlin')))->format('Y-m-d');
}

function daily_schema(): void
{
    static $fertig = false;
    if ($fertig) return;
    $fertig = true;
    db()->exec("CREATE TABLE IF NOT EXISTS kr_daily_spiele (
        discord_id VARCHAR(64) NOT NULL,
        spiel VARCHAR(20) NOT NULL,
        datum DATE NOT NULL,
        daten TEXT NULL,
        punkte INT NOT NULL DEFAULT 0,
        fertig TINYINT NOT NULL DEFAULT 0,
        PRIMARY KEY (discord_id, spiel, datum)
    ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function daily_hole(string $me, string $spiel): ?array
{
    $st = db()->prepare('SELECT daten, punkte, fertig FROM kr_daily_spiele WHERE discord_id = ? AND spiel = ? AND datum = ?');
    $st->execute([$me, $spiel, daily_heute()]);
    return $st->fetch() ?: null;
}

function daily_speichern(string $me, string $spiel, string $daten, int $punkte, bool $fertig): void
{
    db()->prepare('INSERT INTO kr_daily_spiele (discord_id, spiel, datum, daten, punkte, fertig) VALUES (?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE daten = VALUES(daten), punkte = VALUES(punkte), fertig = VALUES(fertig)')
        ->execute([$me, $spiel, daily_heute(), $daten, $punkte, $fertig ? 1 : 0]);
}
