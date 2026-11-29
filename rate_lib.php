<?php
// Version 1.0
// Einfacher Zähler gegen Missbrauch (Brute-Force, Massen-Reset-Mails, Raumcode-Raten).
// Tabelle: kr_rate_limit (bucket PK, zaehler, fenster_start). Siehe SQL-Hinweis unten.

function rate_hit(string $bucket, int $max, int $sekunden): bool
{
    $bucket = substr($bucket, 0, 190);
    db()->prepare(
        'INSERT INTO kr_rate_limit (bucket, zaehler, fenster_start) VALUES (?, 1, NOW())
         ON DUPLICATE KEY UPDATE
           fenster_start = IF(fenster_start < NOW() - INTERVAL ? SECOND, NOW(), fenster_start),
           zaehler = IF(fenster_start < NOW() - INTERVAL ? SECOND, 1, zaehler + 1)'
    )->execute([$bucket, $sekunden, $sekunden]);
    $st = db()->prepare('SELECT zaehler FROM kr_rate_limit WHERE bucket = ?');
    $st->execute([$bucket]);
    return (int)$st->fetchColumn() <= $max;
}

function rate_ip(): string
{
    return (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

// SQL (einmalig ausführen):
// CREATE TABLE kr_rate_limit (
//   bucket VARCHAR(190) NOT NULL PRIMARY KEY,
//   zaehler INT NOT NULL DEFAULT 0,
//   fenster_start DATETIME NOT NULL
// ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
// Version 1.0
