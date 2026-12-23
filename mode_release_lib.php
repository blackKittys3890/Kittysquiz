<?php
// Version 1.0
// Geplante Veröffentlichung von Modi: bis zum Termin ist der Modus für Nutzer gesperrt und zeigt ein Schloss mit Countdown.
// Admins können gesperrte Modi trotzdem testen.
const MODE_RELEASE = [
    // 'codenames' => '2026-12-28 18:00:00',
];
const MODE_RELEASE_ZEITZONE = 'Europe/Berlin';

// Sekunden bis zur Veröffentlichung, oder null wenn der Modus offen ist
function mode_release_restzeit(string $key): ?int
{
    $wert = MODE_RELEASE[$key] ?? null;
    if (!$wert) return null;
    $ziel = new DateTime($wert, new DateTimeZone(MODE_RELEASE_ZEITZONE));
    $rest = $ziel->getTimestamp() - time();
    return $rest > 0 ? $rest : null;
}
