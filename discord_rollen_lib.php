<?php
// Version 1.2
// Discord-Rollen: Verifiziert und Discord bei Discord-Verknüpfung, Google, Vector, Lehrer, VIP und Premium nach Badge.
// Fällt ein Badge weg oder wird die Verknüpfung getrennt, werden die Rollen wieder entfernt.
// Badges kommen aus user_badges() in auth.php; Premium läuft automatisch ab, deshalb gibt es einen täglichen Abgleich.

const KR_DISCORD_ROLLEN = [
    'verifiziert' => '1579526773433962577',
    'discord'     => '1579527192398925884',
    'google'      => '1579527251081560274',
    'vector'      => '1579527305032761364',
    'teacher'     => '1579527406866145421',
    'vip'         => '1579527523513929748',
    'premium'     => '1579527560214220800',
];

function discord_rollen_bereit(): bool
{
    return defined('DISCORD_GUILD_ID') && defined('DISCORD_BOT_TOKEN')
        && DISCORD_GUILD_ID !== '' && DISCORD_BOT_TOKEN !== '';
}

// Eine Rolle für einen Discord-Nutzer setzen oder entfernen. Fehler (z. B. Nutzer nicht auf dem Server) werden ignoriert.
function discord_rolle_aendern(string $discordId, string $roleId, bool $vergeben): void
{
    if (!discord_rollen_bereit()) return;
    $ch = curl_init('https://discord.com/api/guilds/' . DISCORD_GUILD_ID . '/members/' . $discordId . '/roles/' . $roleId);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $vergeben ? 'PUT' : 'DELETE',
        CURLOPT_HTTPHEADER     => ['Authorization: Bot ' . DISCORD_BOT_TOKEN, 'Content-Length: 0'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 8,
    ]);
    $antwort = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    // 204 = erledigt. Alles andere steht im Server-Fehlerprotokoll, damit man die Ursache sieht.
    if ($code !== 204) {
        error_log('KittysQuiz Discord-Rolle ' . $roleId . ' fuer ' . $discordId . ': HTTP ' . $code . ' ' . substr((string)$antwort, 0, 200));
    }
}

// Die numerische Discord-Kennung eines Kontos (Google-, Vector- und lokale Kennungen sind keine Discord-IDs)
function discord_id_fuer(string $profilKey): ?string
{
    foreach (linked_logins($profilKey) as $lk) {
        if (ctype_digit((string)$lk)) return (string)$lk;
    }
    return null;
}

// Alle verwalteten Rollen eines Discord-Nutzers entfernen (z. B. beim Trennen der Discord-Verknüpfung)
function discord_rollen_entfernen(string $discordId): void
{
    foreach (KR_DISCORD_ROLLEN as $roleId) {
        discord_rolle_aendern($discordId, $roleId, false);
    }
}

// Rollen nach Verknüpfung und Badges eines Profils abgleichen
function discord_rollen_sync(string $profilKey): void
{
    if (!discord_rollen_bereit()) {
        error_log('KittysQuiz Discord-Rollen: DISCORD_GUILD_ID oder DISCORD_BOT_TOKEN fehlen in config.php');
        return;
    }
    $discordId = discord_id_fuer($profilKey);
    if ($discordId === null) return; // ohne Discord-Verknüpfung keine Rollen

    $badges = user_badges($profilKey);

    $verknuepft = [];
    foreach (linked_logins($profilKey) as $lk) {
        if (str_starts_with($lk, 'google_')) $verknuepft[] = 'google';
        elseif (str_starts_with($lk, 'vector_')) $verknuepft[] = 'vector';
    }

    $soll = [
        'verifiziert' => true,
        'discord'     => true,
        'google'      => in_array('google', $badges, true) && in_array('google', $verknuepft, true),
        'vector'      => in_array('vector', $badges, true) && in_array('vector', $verknuepft, true),
        'teacher'     => in_array('teacher', $badges, true),
        'vip'         => in_array('vip', $badges, true),
        'premium'     => in_array('premium', $badges, true),
    ];
    foreach (KR_DISCORD_ROLLEN as $name => $roleId) {
        discord_rolle_aendern($discordId, $roleId, $soll[$name]);
    }
}
