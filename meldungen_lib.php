<?php
// Version 1.0
// Meldungen von Chat-Nachrichten (Montagsmaler) und Sprach-/Videoräumen.
// Gespeichert werden nur: wer meldet, wen, Grund, Freitext und bei Chat-Meldungen ein kurzer Ausschnitt.
// Audio und Video werden nie aufgenommen oder gespeichert.
// Meldungen werden nach 30 Tagen automatisch gelöscht.
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

const MELDUNG_AUFBEWAHRUNG_TAGE = 30;
const MELDUNG_GRUENDE = ['Beleidigung', 'Belästigung', 'Spam', 'Betrug', 'Sonstiges'];

function meldung_tabelle(): void
{
    static $fertig = false;
    if ($fertig) return;
    $fertig = true;
    db()->exec("CREATE TABLE IF NOT EXISTS kr_meldungen (
        id INT AUTO_INCREMENT PRIMARY KEY,
        melder_key VARCHAR(64) NOT NULL,
        gemeldet_key VARCHAR(64) NULL,
        gemeldet_name VARCHAR(100) NOT NULL DEFAULT '',
        kontext VARCHAR(10) NOT NULL,
        raum_code VARCHAR(20) NULL,
        grund VARCHAR(40) NOT NULL,
        text TEXT NULL,
        chat_auszug TEXT NULL,
        status VARCHAR(10) NOT NULL DEFAULT 'offen',
        erstellt DATETIME NOT NULL,
        erledigt_am DATETIME NULL,
        erledigt_von VARCHAR(64) NULL,
        KEY idx_status (status, erstellt)
    ) DEFAULT CHARSET=utf8mb4");
}

// Löscht alle Meldungen, die älter als die Aufbewahrungsfrist sind
function meldung_aufraeumen(): void
{
    meldung_tabelle();
    db()->prepare('DELETE FROM kr_meldungen WHERE erstellt < NOW() - INTERVAL ' . MELDUNG_AUFBEWAHRUNG_TAGE . ' DAY')->execute();
}

// Darf dieser Nutzer Meldungen prüfen? Admins und Moderatoren (Rolle moderator).
function meldung_darf_pruefen(): bool
{
    $u = $_SESSION['discord_user'] ?? null;
    if (!$u || (function_exists('is_guest') && is_guest())) return false;
    if (auth_is_admin()) return true;
    try {
        $st = db()->prepare("SELECT 1 FROM kr_roles WHERE user_key = ? AND role = 'moderator'");
        $st->execute([(string)$u['id']]);
        return (bool)$st->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

// Ausschnitt einer Chat-Nachricht: bis zu 5 Nachrichten davor und danach im selben Raum und derselben Runde
function meldung_chat_auszug(int $raumId, int $runde, int $nachrichtId): array
{
    $vorher = db()->prepare('SELECT id, name, text, treffer FROM kr_mm_chat WHERE room_id = ? AND runde = ? AND id < ? ORDER BY id DESC LIMIT 5');
    $vorher->execute([$raumId, $runde, $nachrichtId]);
    $nachher = db()->prepare('SELECT id, name, text, treffer FROM kr_mm_chat WHERE room_id = ? AND runde = ? AND id > ? ORDER BY id LIMIT 5');
    $nachher->execute([$raumId, $runde, $nachrichtId]);
    $liste = array_reverse($vorher->fetchAll(PDO::FETCH_ASSOC));
    $mitte = db()->prepare('SELECT id, name, text, treffer FROM kr_mm_chat WHERE id = ?');
    $mitte->execute([$nachrichtId]);
    foreach ($mitte->fetchAll(PDO::FETCH_ASSOC) as $r) $liste[] = $r;
    foreach ($nachher->fetchAll(PDO::FETCH_ASSOC) as $r) $liste[] = $r;

    $auszug = [];
    foreach ($liste as $r) {
        $auszug[] = [
            'name' => (string)$r['name'],
            'text' => (string)$r['text'],
            'treffer' => (bool)$r['treffer'],
            'gemeldet' => (int)$r['id'] === $nachrichtId,
        ];
    }
    return $auszug;
}

// Eine Meldung speichern. Vorher werden abgelaufene Meldungen gelöscht.
function meldung_speichern(array $d): void
{
    meldung_tabelle();
    meldung_aufraeumen();
    db()->prepare('INSERT INTO kr_meldungen (melder_key, gemeldet_key, gemeldet_name, kontext, raum_code, grund, text, chat_auszug, status, erstellt)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, \'offen\', NOW())')
        ->execute([
            $d['melder_key'],
            $d['gemeldet_key'] ?? null,
            mb_substr((string)$d['gemeldet_name'], 0, 100),
            $d['kontext'],
            $d['raum_code'] ?? null,
            $d['grund'],
            $d['text'] ?? null,
            $d['chat_auszug'] ?? null,
        ]);
}
