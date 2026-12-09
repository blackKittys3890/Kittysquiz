<?php
// Version 1.0
// Gemeinsame Anmeldung für GitHub, Microsoft, Reddit und Steam.
// Setzt die Session wie bei Discord und Google und leitet weiter.
require_once __DIR__ . '/auth.php';

// Ob ein Anbieter in config.php eingerichtet ist (sonst Button ausblenden)
function oauth_anbieter_aktiv(string $anbieter): bool
{
    switch ($anbieter) {
        case 'github':    return defined('GITHUB_CLIENT_ID') && defined('GITHUB_CLIENT_SECRET') && defined('GITHUB_REDIRECT_URI');
        case 'microsoft': return defined('MICROSOFT_CLIENT_ID') && defined('MICROSOFT_CLIENT_SECRET') && defined('MICROSOFT_REDIRECT_URI');
        case 'reddit':    return defined('REDDIT_CLIENT_ID') && defined('REDDIT_CLIENT_SECRET') && defined('REDDIT_REDIRECT_URI');
        case 'steam':     return defined('STEAM_RETURN_URI');
    }
    return false;
}

// Einheitlich: Konto anlegen oder anmelden, E-Mail übernehmen, weiterleiten
function oauth_anmelden(string $loginKey, string $name, ?string $avatar, string $email, bool $emailVerifiziert): void
{
    $name = mb_substr($name !== '' ? $name : 'Spieler', 0, 60);
    session_regenerate_id(true);
    $main = canonical_key($loginKey);
    auth_save_provider_avatar($loginKey, $avatar);
    $_SESSION['discord_user'] = [
        'id'         => $main,
        'name'       => $name,
        'username'   => $name,
        'avatar'     => $avatar,
        'premium'    => 0,
        'decoration' => null,
    ];
    $_SESSION['discord_user'] = auth_apply_profile($_SESSION['discord_user']);
    $_SESSION['begruessung'] = $name;

    auth_store_provider_email($main, $email, $emailVerifiziert);

    if (remember_wanted()) {
        remember_set($_SESSION['discord_user']);
    }

    $target = $_SESSION['after_login'] ?? 'lobby.php';
    unset($_SESSION['after_login']);
    header('Location: ' . $target);
    exit;
}

// Kleine Hilfe für HTTP-Aufrufe mit cURL
function oauth_http(string $url, array $optionen = []): ?array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, $optionen + [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15]);
    $antwort = curl_exec($ch);
    curl_close($ch);
    if ($antwort === false) return null;
    $daten = json_decode($antwort, true);
    return is_array($daten) ? $daten : null;
}
// Version 1.0
