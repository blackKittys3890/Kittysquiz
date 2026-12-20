<?php
// Version 1.0
// Öffentliche Spieler-ID: eine zufällige 8-stellige Zahl je Konto.
// Sie ist nicht die interne Kennung (z. B. Discord-ID) und wird nirgends daraus abgeleitet.
// Der Inhaber kann sie neu erzeugen lassen. Die alte ID zeigt danach auf kein Konto mehr.
require_once __DIR__ . '/db.php';

function spieler_id_tabelle(): void
{
    static $fertig = false;
    if ($fertig) return;
    $fertig = true;
    db()->exec("CREATE TABLE IF NOT EXISTS kr_spieler_ids (
        user_key VARCHAR(64) NOT NULL PRIMARY KEY,
        spieler_id CHAR(8) NOT NULL UNIQUE,
        erstellt DATETIME NOT NULL
    ) DEFAULT CHARSET=utf8mb4");
}

// Die ID eines Kontos. Hat das Konto noch keine, wird eine zufällige vergeben.
function spieler_id_fuer(string $userKey): string
{
    spieler_id_tabelle();
    $st = db()->prepare('SELECT spieler_id FROM kr_spieler_ids WHERE user_key = ?');
    $st->execute([$userKey]);
    $vorhanden = $st->fetchColumn();
    if ($vorhanden) return (string)$vorhanden;
    return spieler_id_vergeben($userKey);
}

// Neue zufällige ID für ein Konto. Die alte ID wird ungültig.
function spieler_id_neu(string $userKey): string
{
    spieler_id_tabelle();
    db()->prepare('DELETE FROM kr_spieler_ids WHERE user_key = ?')->execute([$userKey]);
    return spieler_id_vergeben($userKey);
}

function spieler_id_vergeben(string $userKey): string
{
    for ($i = 0; $i < 10; $i++) {
        $id = str_pad((string)random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT);
        $st = db()->prepare('INSERT IGNORE INTO kr_spieler_ids (user_key, spieler_id, erstellt) VALUES (?, ?, NOW())');
        $st->execute([$userKey, $id]);
        if ($st->rowCount() > 0) return $id;
    }
    throw new RuntimeException('Spieler-ID konnte nicht erzeugt werden.');
}

// Zu einer ID das Konto finden. Gibt null zurück, wenn es die ID nicht gibt.
function spieler_key_fuer_id(string $id): ?string
{
    if (!preg_match('/^\d{8}$/', $id)) return null;
    spieler_id_tabelle();
    $st = db()->prepare('SELECT user_key FROM kr_spieler_ids WHERE spieler_id = ?');
    $st->execute([$id]);
    $key = $st->fetchColumn();
    return $key === false ? null : (string)$key;
}
