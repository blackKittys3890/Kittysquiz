<?php
// Version 1.0
// Werwolf: Ansagen. Ermittelt aus dem Spielstand, welche Sprachdateien in welcher Reihenfolge laufen.
// Dateien: modes/werwolf/voice/{de|en}/{name}.mp3 (in beiden Ordnern gleiche Namen).
// Fehlt eine Datei, wird sie im Browser übersprungen. Namen von Personen werden nie angesagt.

const WW_VOICE_SPRACHEN = ['de', 'en'];

// Sprache auf einen erlaubten Wert bringen (Standard: de)
function ww_voice_sprache(?string $s): string
{
    return in_array($s, WW_VOICE_SPRACHEN, true) ? $s : 'de';
}

// Web-Pfad einer Ansage in der gewählten Sprache
function ww_voice_url(string $sprache, string $name): string
{
    return '/modes/werwolf/voice/' . ww_voice_sprache($sprache) . '/' . $name . '.mp3';
}

// Ansagen für den aktuellen Stand.
// Liefert ['id' => ..., 'dateien' => [...]]. Die id ändert sich nur, wenn sich der Stand ändert.
// So spielt der Host eine Ansage nur einmal, auch wenn der Spielstand alle 2 Sekunden abgefragt wird.
function ww_ansagen(array $g, array $spieler): array
{
    $phase  = (string)($g['phase'] ?? 'idle');
    $tag    = (int)($g['tag'] ?? 0);
    $tote   = $g['letzte_tote'] !== '' ? explode(',', (string)$g['letzte_tote']) : [];
    $aus    = (string)($g['ausschluss'] ?? '');
    $sieger = (string)($g['sieger'] ?? '');

    $id = implode('|', [$phase, $tag, implode(',', $tote), $aus, $sieger]);
    $dateien = [];

    // Rollen, die in dieser Runde mitspielen, und die, die noch leben
    $vorhanden = [];
    $lebend = [];
    foreach ($spieler as $p) {
        $vorhanden[$p['rolle']] = true;
        if ((int)$p['lebt'] === 1) $lebend[$p['rolle']] = true;
    }

    if ($phase === 'nacht') {
        if ($tag === 1) {
            $dateien[] = 'spielstart';
        } else {
            // Ergebnis der Abstimmung vom Tag davor
            $dateien[] = $aus !== '' ? 'ausschluss' : 'gleichstand';
        }
        $dateien[] = 'nacht_beginnt';
        if (isset($lebend['werwolf'])) $dateien[] = 'werwoelfe_erwachen';
        if (isset($lebend['seherin'])) $dateien[] = 'seherin_erwacht';
        if (isset($lebend['hexe']))    $dateien[] = 'hexe_erwacht';
    } elseif ($phase === 'tag') {
        // Schlafende Rollen zuerst, dann der Tag mit dem Ergebnis der Nacht
        if (isset($vorhanden['werwolf'])) $dateien[] = 'werwoelfe_schlafen';
        if (isset($vorhanden['seherin'])) $dateien[] = 'seherin_schlaeft';
        if (isset($vorhanden['hexe']))    $dateien[] = 'hexe_schlaeft';
        $dateien[] = 'tag_beginnt';
        $anz = count($tote);
        if ($anz === 0)     $dateien[] = 'niemand_gestorben';
        elseif ($anz === 1) $dateien[] = 'tote_eine';
        else                $dateien[] = 'tote_mehrere';
        $dateien[] = 'abstimmung_beginnt';
    } elseif ($phase === 'vorbei') {
        if ($sieger === 'dorf')     $dateien[] = 'sieg_dorf';
        if ($sieger === 'werwolf')  $dateien[] = 'sieg_werwoelfe';
        $dateien[] = 'spiel_ende';
    }
    // idle: keine Ansage

    return ['id' => $id, 'dateien' => $dateien];
}
// Version 1.0
