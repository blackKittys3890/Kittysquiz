<?php
// Version 1.13
require_once dirname(__DIR__) . '/i18n.php';
// Gemeinsame Helfer für das Host-Menü: Einstellungen je Raum speichern und abrufen.
// Jede Einstellung hat einen aktiven Wert (sval) und optional einen vorgemerkten Wert (pval),
// der mit hs_apply_pending() zum nächsten Rundenstart übernommen wird.

function hs_q(string $sql, array $p = []): PDOStatement {
    $s = db()->prepare($sql);
    $s->execute($p);
    return $s;
}

function hs_ensure_hosts_table(): void {
    kr_room_hosts_ensure();
}

function hs_hosts(int $roomId): array {
    hs_ensure_hosts_table();
    return hs_q('SELECT h.discord_id, p.username
        FROM kr_room_hosts h
        LEFT JOIN kr_room_players p ON p.room_id = h.room_id AND p.discord_id = h.discord_id
        WHERE h.room_id = ? ORDER BY p.username, h.discord_id', [$roomId])->fetchAll();
}

function hs_defs(): array {
    return [
        'zeit_frage'  => ['label' => t('hs.zeit_frage'), 'unit' => t('hs.sekunden'), 'min' => 5, 'max' => 120],
        'startleben'  => ['label' => t('hs.startleben'), 'unit' => '', 'min' => 1, 'max' => 5],
        'startjoker'  => ['label' => t('hs.startjoker'), 'unit' => '', 'min' => 0, 'max' => 5],
        'runden'      => ['label' => t('hs.boards'), 'unit' => t('hs.boards_wert'), 'min' => 1, 'max' => 2],
        'sechs_modus' => ['label' => t('hs.sechs'), 'unit' => '', 'min' => 0, 'max' => 1,
                          'choices' => [0 => t('hs.sechs_0'), 1 => t('hs.sechs_1')]],
        'nacht_modus' => ['label' => t('hs.nacht'), 'unit' => '', 'min' => 0, 'max' => 1,
                          'choices' => [0 => t('hs.nacht_0'), 1 => t('hs.nacht_1')]],
    ];
}

// Schlüssel mit fester Auswahl (Dropdown) statt Zahlenfeld
function hs_is_choice(string $key): bool {
    return isset(hs_defs()[$key]['choices']);
}

function hs_mode_urls(): array {
    return [
        'points'       => '/modes/board/board.php',
        'schnellmodus' => '/modes/board/board.php',
        'hearts'       => '/modes/herzen/herzen.php',
        'last_man_standing' => '/modes/last_man_standing/lms.php',
        'eingestuhlt'  => '/modes/eingestuhlt/eingestuhlt.php',
        'dumm_drauf'   => '/modes/dumm_drauf/dumm_drauf.php',
        'werwolf'      => '/modes/werwolf/werwolf.php',
        'aktivitaet'   => '/modes/aktivitaet/raum.php',
        'higher_lower' => '/modes/higher_lower/raum.php',
        'stadt_land_fluss' => '/modes/stadt_land_fluss/slf.php',
        'montagsmaler' => '/modes/montagsmaler/mm.php',
        'wuerde_eher' => '/modes/wuerde_eher/wuerde_eher.php',
        'zwei_wahrheiten' => '/modes/zwei_wahrheiten/zwl.php',
        'kategorien_bombe' => '/modes/kategorien_bombe/kb.php',
        'imposter' => '/modes/imposter/imp.php',
        'stadt_land_luege' => '/modes/stadt_land_luege/slg.php',
        'schaetz_imposter' => '/modes/schaetz_imposter/sch.php',
        'meinungs_imposter' => '/modes/meinungs_imposter/mei.php',
        'emoji_erklaerer' => '/modes/emoji_erklaerer/emo.php',
        'stille_post' => '/modes/stille_post/sp.php',
        'speed_kopie' => '/modes/speed_kopie/sk.php',
        'codenames' => '/modes/codenames/codenames.php',
    ];
}

function hs_mode_labels(): array {
    return [
        'points'       => 'Punkte-Board',
        'hearts'       => 'Der Dümmste Fliegt',
        'last_man_standing' => 'Last Man Standing',
        'eingestuhlt'  => 'Eingeschult',
        'schnellmodus' => 'Schnellmodus',
        'dumm_drauf'   => 'Hau drauf',
        'werwolf'      => 'Werwolf',
        'aktivitaet'   => 'Activity-Raum',
        'higher_lower' => 'Höher oder tiefer',
        'stadt_land_fluss' => 'Stadt Land Fluss',
        'montagsmaler' => 'Montagsmaler',
        'wuerde_eher' => 'Wer würde eher…?',
        'zwei_wahrheiten' => '2 Wahrheiten, 1 Lüge',
        'kategorien_bombe' => 'Kategorien-Bombe',
        'imposter' => 'Imposter-Wortspiel',
        'stadt_land_luege' => 'Stadt, Land, Lüge',
        'schaetz_imposter' => 'Schätz-Imposter',
        'meinungs_imposter' => 'Meinungs-Imposter',
        'emoji_erklaerer' => 'Emoji-Erklärer',
        'stille_post' => 'Stille Post Extrem',
        'speed_kopie' => 'Speed-Kopie',
        'codenames' => 'Codenames',
    ];
}

function hs_mode_url(string $mode, string $code): string {
    return hs_mode_urls()[$mode] . '?code=' . urlencode($code);
}

// Nur Modi, die der Host gerade wählen darf (Test-Modi und Sperren beachten)
function hs_mode_options(): array {
    $out = [];
    foreach (hs_mode_labels() as $key => $label) {
        if (function_exists('mode_selectable') && !mode_selectable($key)) continue;
        $out[$key] = $label . (function_exists('mode_enabled') && !mode_enabled($key) ? ' (Test)' : '');
    }
    return $out;
}

// Alle gespeicherten Einstellungen eines Raums: skey => ['sval' => ?int, 'pval' => ?int]
function hs_load(int $roomId): array {
    $out = [];
    foreach (hs_q('SELECT skey, sval, pval FROM kr_room_settings WHERE room_id = ?', [$roomId])->fetchAll() as $r) {
        $out[$r['skey']] = [
            'sval' => $r['sval'] === null ? null : (int)$r['sval'],
            'pval' => $r['pval'] === null ? null : (int)$r['pval'],
        ];
    }
    return $out;
}

// Aktiver Wert: gespeicherter Wert oder der Modus-Standard
function hs_value(int $roomId, string $key, int $fallback): int {
    $r = hs_q('SELECT sval FROM kr_room_settings WHERE room_id = ? AND skey = ?', [$roomId, $key])->fetch();
    return ($r && $r['sval'] !== null) ? (int)$r['sval'] : $fallback;
}

// Sofort wirksam: aktiven Wert setzen, Vormerkung löschen
function hs_save_now(int $roomId, string $key, int $val): void {
    hs_q('INSERT INTO kr_room_settings (room_id, skey, sval, pval) VALUES (?, ?, ?, NULL)
          ON DUPLICATE KEY UPDATE sval = VALUES(sval), pval = NULL', [$roomId, $key, $val]);
}

// Ab nächster Runde: nur vormerken
function hs_save_pending(int $roomId, string $key, int $val): void {
    hs_q('INSERT INTO kr_room_settings (room_id, skey, pval) VALUES (?, ?, ?)
          ON DUPLICATE KEY UPDATE pval = VALUES(pval)', [$roomId, $key, $val]);
}

// Wirkt einen Wert direkt im laufenden Spiel des jeweiligen Modus
function hs_sync_now(int $roomId, string $key, int $val): void {
    try {
        if ($key === 'sechs_modus') {
            hs_q('UPDATE kr_ei_game SET sechs_modus = ? WHERE room_id = ?', [$val === 1 ? 'zaehlen' : 'kick', $roomId]);
        } elseif ($key === 'nacht_modus') {
            hs_q('UPDATE kr_ww_game SET nacht_modus = ? WHERE room_id = ?', [$val === 1 ? 'host' : 'app', $roomId]);
        }
    } catch (PDOException $e) {
        // Die Tabelle des Modus fehlt noch (SQL nicht eingespielt): nichts tun
    }
}

// Beim Start einer neuen Runde aufrufen: vorgemerkte Werte übernehmen und in den Modus schreiben
function hs_apply_pending(int $roomId): void {
    $rows = hs_q('SELECT skey, pval FROM kr_room_settings WHERE room_id = ? AND pval IS NOT NULL', [$roomId])->fetchAll();
    foreach ($rows as $r) {
        hs_q('UPDATE kr_room_settings SET sval = pval, pval = NULL WHERE room_id = ? AND skey = ?', [$roomId, $r['skey']]);
        hs_sync_now($roomId, $r['skey'], (int)$r['pval']);
    }
}
