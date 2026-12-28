<?php
require_once dirname(__DIR__) . '/host_settings_lib.php';
// Version 1.0
// Werwolf: Spielregeln und Auswertung. Wird von ww_api.php und ww_state.php genutzt.
// Rollen: Werwolf, Dorfbewohner, Seherin, Hexe, Dorfmatratze (ohne Fähigkeit, wie ein Dorfbewohner).

const WW_ROLLEN_NAMEN = [
    'werwolf'  => 'Werwolf',
    'dorf'     => 'Dorfbewohner',
    'seherin'  => 'Seherin',
    'hexe'     => 'Hexe',
    'matratze' => 'Dorfmatratze',
];

// Spielstand des Raums (legt bei Bedarf eine leere Zeile an)
function ww_game(int $roomId): array
{
    db()->prepare('INSERT IGNORE INTO kr_ww_game (room_id) VALUES (?)')->execute([$roomId]);
    $st = db()->prepare('SELECT * FROM kr_ww_game WHERE room_id = ?');
    $st->execute([$roomId]);
    return $st->fetch() ?: [];
}

// Nur feste Feldnamen aus dem Code, nie Nutzereingaben
function ww_set_game(int $roomId, array $felder): void
{
    $sets = [];
    $werte = [];
    foreach ($felder as $feld => $wert) {
        $sets[] = $feld . ' = ?';
        $werte[] = $wert;
    }
    $werte[] = $roomId;
    db()->prepare('UPDATE kr_ww_game SET ' . implode(', ', $sets) . ' WHERE room_id = ?')->execute($werte);
}

// Alle Spieler der laufenden Runde mit Name und Profilbild
function ww_spieler(int $roomId): array
{
    $st = db()->prepare('
        SELECT w.discord_id, w.rolle, w.lebt, w.hexe_heil, w.hexe_gift, p.username, p.avatar
        FROM kr_ww_players w
        JOIN kr_room_players p ON p.room_id = w.room_id AND p.discord_id COLLATE utf8mb4_unicode_ci = w.discord_id COLLATE utf8mb4_unicode_ci
        WHERE w.room_id = ?
        ORDER BY p.joined_at, w.discord_id
    ');
    $st->execute([$roomId]);
    return $st->fetchAll();
}

// Wer ist gerade im Raum (in den letzten 10 Sekunden aktiv)?
function ww_anwesende(int $roomId): array
{
    $st = db()->prepare('SELECT discord_id FROM kr_room_players WHERE room_id = ? AND last_seen > NOW() - INTERVAL 10 SECOND ORDER BY joined_at');
    $st->execute([$roomId]);
    return array_column($st->fetchAll(), 'discord_id');
}

// Neue Runde: Rollen verteilen. Gibt eine Fehlermeldung zurück oder null.
function ww_start(int $roomId, bool $seherin, bool $hexe, bool $matratze, string $nachtModus, bool $zuschauer): ?string
{
    $ids = ww_anwesende($roomId);
    $n = count($ids);
    if ($n < 3) {
        return 'Mindestens 3 Spieler müssen im Raum sein.';
    }
    shuffle($ids);

    $rollen = array_fill(0, max(1, intdiv($n, 4)), 'werwolf');
    if ($seherin && $n >= 4)  $rollen[] = 'seherin';
    if ($hexe && $n >= 5)     $rollen[] = 'hexe';
    if ($matratze && $n >= 6) $rollen[] = 'matratze';
    while (count($rollen) < $n) $rollen[] = 'dorf';
    shuffle($rollen);

    db()->prepare('DELETE FROM kr_ww_players WHERE room_id = ?')->execute([$roomId]);
    db()->prepare('DELETE FROM kr_ww_aktionen WHERE room_id = ?')->execute([$roomId]);
    db()->prepare('DELETE FROM kr_ww_stimmen WHERE room_id = ?')->execute([$roomId]);
    $ins = db()->prepare('INSERT INTO kr_ww_players (room_id, discord_id, rolle) VALUES (?, ?, ?)');
    foreach ($ids as $i => $id) {
        $ins->execute([$roomId, $id, $rollen[$i]]);
    }

    ww_set_game($roomId, [
        'phase' => 'nacht', 'tag' => 1, 'nacht_modus' => $nachtModus, 'zuschauer' => $zuschauer ? 1 : 0,
        'letzte_tote' => '', 'ausschluss' => '', 'sieger' => '',
    ]);
    return null;
}

// Spiel beenden: alle Rollen und Aktionen löschen
function ww_ende(int $roomId): void
{
    db()->prepare('DELETE FROM kr_ww_players WHERE room_id = ?')->execute([$roomId]);
    db()->prepare('DELETE FROM kr_ww_aktionen WHERE room_id = ?')->execute([$roomId]);
    db()->prepare('DELETE FROM kr_ww_stimmen WHERE room_id = ?')->execute([$roomId]);
    ww_set_game($roomId, ['phase' => 'idle', 'tag' => 0, 'letzte_tote' => '', 'ausschluss' => '', 'sieger' => '']);
}

// Eine Nachtaktion speichern. Hexe-Aktionen ersetzen sich gegenseitig.
function ww_aktion_speichern(int $roomId, int $tag, string $actor, string $aktion, ?string $ziel): void
{
    if (str_starts_with($aktion, 'hexe_')) {
        db()->prepare("DELETE FROM kr_ww_aktionen WHERE room_id = ? AND tag = ? AND discord_id = ? AND aktion LIKE 'hexe\\_%'")
            ->execute([$roomId, $tag, $actor]);
    } else {
        db()->prepare('DELETE FROM kr_ww_aktionen WHERE room_id = ? AND tag = ? AND discord_id = ? AND aktion = ?')
            ->execute([$roomId, $tag, $actor, $aktion]);
    }
    db()->prepare('INSERT INTO kr_ww_aktionen (room_id, tag, discord_id, aktion, ziel) VALUES (?, ?, ?, ?, ?)')
        ->execute([$roomId, $tag, $actor, $aktion, $ziel]);
}

// Meistgewählte Person der Werwölfe. Bei Gleichstand: live null, bei Auswertung zufällig unter den Gleichauf.
function ww_wolf_opfer(int $roomId, int $tag, bool $auswerten): ?string
{
    $st = db()->prepare("SELECT ziel, COUNT(*) AS c FROM kr_ww_aktionen WHERE room_id = ? AND tag = ? AND aktion = 'wolf' AND ziel IS NOT NULL GROUP BY ziel ORDER BY c DESC");
    $st->execute([$roomId, $tag]);
    $zeilen = $st->fetchAll();
    if (!$zeilen) return null;
    $max = (int)$zeilen[0]['c'];
    $oben = array_values(array_filter($zeilen, fn($z) => (int)$z['c'] === $max));
    if (count($oben) === 1) return (string)$oben[0]['ziel'];
    if (!$auswerten) return null;
    return (string)$oben[array_rand($oben)]['ziel'];
}

// Hat jeder, der heute Nacht eine Aufgabe hat, schon gehandelt?
// Gibt [erledigt, gesamt, offen (Liste der Ids mit fehlender Aktion)] zurück.
function ww_fortschritt(int $roomId, int $tag): array
{
    $aktionen = db()->prepare('SELECT discord_id, aktion FROM kr_ww_aktionen WHERE room_id = ? AND tag = ?');
    $aktionen->execute([$roomId, $tag]);
    $gemacht = [];
    foreach ($aktionen->fetchAll() as $a) {
        $gemacht[$a['discord_id']][] = $a['aktion'];
    }
    $erledigt = 0; $gesamt = 0; $offen = [];
    foreach (ww_spieler($roomId) as $p) {
        if (!(int)$p['lebt']) continue;
        $ok = null;
        if ($p['rolle'] === 'werwolf') $ok = in_array('wolf', $gemacht[$p['discord_id']] ?? [], true);
        if ($p['rolle'] === 'seherin') $ok = in_array('seherin', $gemacht[$p['discord_id']] ?? [], true);
        if ($p['rolle'] === 'hexe')    $ok = !empty(array_filter($gemacht[$p['discord_id']] ?? [], fn($a) => str_starts_with($a, 'hexe_')));
        if ($ok === null) continue;
        $gesamt++;
        if ($ok) $erledigt++; else $offen[] = $p['discord_id'];
    }
    return [$erledigt, $gesamt, $offen];
}

// Sieg prüfen: keine Werwölfe mehr = Dorf gewinnt. Werwölfe ≥ Rest = Werwölfe gewinnen.
function ww_pruefe_sieg(int $roomId): ?string
{
    $w = 0; $o = 0;
    foreach (ww_spieler($roomId) as $p) {
        if (!(int)$p['lebt']) continue;
        if ($p['rolle'] === 'werwolf') $w++; else $o++;
    }
    $sieger = null;
    if ($w === 0) $sieger = 'dorf';
    elseif ($w >= $o) $sieger = 'werwolf';
    if ($sieger !== null) {
        ww_set_game($roomId, ['phase' => 'vorbei', 'sieger' => $sieger]);
    }
    return $sieger;
}

// Nacht auswerten: Werwolf-Opfer, Hexen-Tränke, Tote setzen, Tag beginnt
function ww_nacht_auswerten(int $roomId): void
{
    $g = ww_game($roomId);
    $tag = (int)$g['tag'];
    $opfer = ww_wolf_opfer($roomId, $tag, true);

    $heil = null; $gift = null;
    $hexe = null;
    foreach (ww_spieler($roomId) as $p) {
        if ($p['rolle'] === 'hexe' && (int)$p['lebt']) { $hexe = $p; break; }
    }
    if ($hexe !== null) {
        $st = db()->prepare("SELECT aktion, ziel FROM kr_ww_aktionen WHERE room_id = ? AND tag = ? AND discord_id = ? AND aktion LIKE 'hexe\\_%'");
        $st->execute([$roomId, $tag, $hexe['discord_id']]);
        foreach ($st->fetchAll() as $a) {
            if ($a['aktion'] === 'hexe_heil' && (int)$hexe['hexe_heil'] === 1 && $a['ziel'] !== null) $heil = (string)$a['ziel'];
            if ($a['aktion'] === 'hexe_gift' && (int)$hexe['hexe_gift'] === 1 && $a['ziel'] !== null) $gift = (string)$a['ziel'];
        }
    }

    $tote = [];
    $gerettet = false;
    if ($heil !== null && $heil === $opfer) {
        $gerettet = true;
        db()->prepare('UPDATE kr_ww_players SET hexe_heil = 0 WHERE room_id = ? AND discord_id = ?')->execute([$roomId, $hexe['discord_id']]);
    }
    if ($opfer !== null && !$gerettet) $tote[] = $opfer;
    if ($gift !== null) {
        $tote[] = $gift;
        db()->prepare('UPDATE kr_ww_players SET hexe_gift = 0 WHERE room_id = ? AND discord_id = ?')->execute([$roomId, $hexe['discord_id']]);
    }
    $tote = array_values(array_unique($tote));
    foreach ($tote as $id) {
        db()->prepare('UPDATE kr_ww_players SET lebt = 0 WHERE room_id = ? AND discord_id = ?')->execute([$roomId, $id]);
    }

    ww_set_game($roomId, ['phase' => 'tag', 'letzte_tote' => implode(',', $tote)]);
    ww_pruefe_sieg($roomId);
}

// Am Tag: meiste Stimmen scheiden aus. Gleichstand: niemand.
function ww_tag_auszaehlen(int $roomId): void
{
    $g = ww_game($roomId);
    $tag = (int)$g['tag'];
    $st = db()->prepare('SELECT ziel, COUNT(*) AS c FROM kr_ww_stimmen WHERE room_id = ? AND tag = ? GROUP BY ziel ORDER BY c DESC');
    $st->execute([$roomId, $tag]);
    $zeilen = $st->fetchAll();
    $ausschluss = '';
    if ($zeilen) {
        $max = (int)$zeilen[0]['c'];
        $oben = array_values(array_filter($zeilen, fn($z) => (int)$z['c'] === $max));
        if (count($oben) === 1) {
            $ausschluss = (string)$oben[0]['ziel'];
            db()->prepare('UPDATE kr_ww_players SET lebt = 0 WHERE room_id = ? AND discord_id = ?')->execute([$roomId, $ausschluss]);
        }
    }
    hs_apply_pending($roomId);
    ww_set_game($roomId, ['phase' => 'nacht', 'tag' => $tag + 1, 'letzte_tote' => '', 'ausschluss' => $ausschluss]);
    ww_pruefe_sieg($roomId);
}
