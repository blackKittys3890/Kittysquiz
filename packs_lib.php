<?php
// Version 1.0
// Packs: vom Admin erstellte Sammlungen aus Spielmodi und vorgeschlagenen Kategorien.
// Erscheinen auf der Lobby als Karten mit Vorschau. Tabellen legt die Seite selbst an.
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/modes/host_settings_lib.php';

function pack_schema(): void {
    static $fertig = false;
    if ($fertig) return;
    db()->exec('CREATE TABLE IF NOT EXISTS kr_packs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(80) NOT NULL,
        beschreibung VARCHAR(300) NOT NULL DEFAULT \'\',
        aktiv TINYINT(1) NOT NULL DEFAULT 1,
        sort INT NOT NULL DEFAULT 0,
        erstellt TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    db()->exec('CREATE TABLE IF NOT EXISTS kr_pack_modes (
        pack_id INT NOT NULL,
        mode VARCHAR(40) NOT NULL,
        PRIMARY KEY (pack_id, mode)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    db()->exec('CREATE TABLE IF NOT EXISTS kr_pack_kategorien (
        id INT AUTO_INCREMENT PRIMARY KEY,
        pack_id INT NOT NULL,
        name VARCHAR(80) NOT NULL,
        KEY idx_pack (pack_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $fertig = true;
}

// Packs mit Modi und Kategorien, für die Lobby (nur aktive, außer $nurAktiv ist false)
function pack_liste(bool $nurAktiv = true): array {
    pack_schema();
    $sql = 'SELECT id, name, beschreibung, aktiv, sort FROM kr_packs' . ($nurAktiv ? ' WHERE aktiv = 1' : '') . ' ORDER BY sort, id';
    $packs = db()->query($sql)->fetchAll();
    foreach ($packs as &$p) {
        $id = (int)$p['id'];
        $st = db()->prepare('SELECT mode FROM kr_pack_modes WHERE pack_id = ?');
        $st->execute([$id]);
        $p['modes'] = $st->fetchAll(PDO::FETCH_COLUMN);
        $st = db()->prepare('SELECT name FROM kr_pack_kategorien WHERE pack_id = ? ORDER BY id');
        $st->execute([$id]);
        $p['kategorien'] = $st->fetchAll(PDO::FETCH_COLUMN);
    }
    unset($p);
    return $packs;
}
