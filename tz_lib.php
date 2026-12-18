<?php
// Version 1.0
// Zeitzone des Nutzers: der Browser meldet sie in einem Cookie (kr_tz). Gespeichert wird weiter in Berlin-Zeit.
const KR_SPEICHER_TZ = 'Europe/Berlin';

// Zeitzone des Nutzers aus dem Cookie. Ungültige Werte fallen auf Berlin zurück.
function kr_tz_user(): DateTimeZone
{
    $name = (string)($_COOKIE['kr_tz'] ?? '');
    if ($name !== '' && in_array($name, timezone_identifiers_list(), true)) {
        return new DateTimeZone($name);
    }
    return new DateTimeZone(KR_SPEICHER_TZ);
}

// Datums- oder Zeitwert aus der Datenbank (Berlin-Zeit) in die Zeitzone des Nutzers umrechnen.
function kr_zeit(?string $wert, string $format = 'd.m.Y H:i'): string
{
    if ($wert === null || trim($wert) === '') return '';
    try {
        $d = new DateTime($wert, new DateTimeZone(KR_SPEICHER_TZ));
        $d->setTimezone(kr_tz_user());
        return $d->format($format);
    } catch (Throwable $e) {
        return (string)$wert;
    }
}

// Browser-Zeitzone ins Cookie schreiben. Beim allerersten Besuch einmal neu laden, damit die Zeiten gleich stimmen.
function kr_tz_script(): string
{
    return '<script>(function(){try{var z=Intl.DateTimeFormat().resolvedOptions().timeZone;'
        . 'var m=document.cookie.match(/(?:^|; )kr_tz=([^;]*)/);var alt=m?decodeURIComponent(m[1]):"";'
        . 'if(z&&z!==alt){document.cookie="kr_tz="+encodeURIComponent(z)+";path=/;max-age=31536000;SameSite=Lax";'
        . 'if(!alt){location.reload();}}}catch(e){}})();</script>' . "\n";
}
