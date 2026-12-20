<?php
// Version 1.6
// Discord-Rollen: Verifiziert und Discord bei Discord-Verknüpfung, Google, Vector, Lehrer, VIP und Premium nach Badge.
// Fällt ein Badge weg oder wird die Verknüpfung getrennt, werden die Rollen wieder entfernt.
// Badges kommen aus user_badges() in auth.php; Premium läuft automatisch ab, deshalb gibt es einen täglichen Abgleich.
// Die Webseite ruft Discord nicht mehr selbst auf. Sie legt Aufträge in kr_rollen_auftraege ab, und der Discord-Bot holt sie
// über api/bot.php (aktion=offen) ab und meldet sie zurück (aktion=erledigt / fehler).

// Aktuelle Rollen-IDs (neuer Server-Stand). Verknüpfte Konten bekommen eine Rolle, sobald sie verknüpft sind.
const KR_DISCORD_ROLLEN = [
    'verifiziert' => '1583995610577633341',
    'teacher'     => '1583995512510611650',
    'vip'         => '1583995527341674706',
    'premium'     => '1583995489005871197',
    'discord'     => '1583981403924865115',
    'google'      => '1583981415605993582',
    'vector'      => '1583981442684166234',
    'epic'        => '1583981839473840249',
    'tiktok'      => '1583981823938138182',
    'steam'       => '1583981762655162509',
    'spotify'     => '1583981788609511524',
    'facebook'    => '1583981720871510137',
    'github'      => '1583981698570260631',
    'twitch'      => '1583981744707604621',
];
// Anbieter, deren Verknüpfung eine Rolle gibt
const KR_VERKNUEPFT_ROLLEN = ['google', 'vector', 'epic', 'tiktok', 'steam', 'spotify', 'facebook', 'github', 'twitch'];

function discord_rollen_bereit(): bool
{
    return defined('DISCORD_GUILD_ID') && defined('DISCORD_BOT_TOKEN')
        && DISCORD_GUILD_ID !== '' && DISCORD_BOT_TOKEN !== '';
}

// Tabellen für Rollenaufträge und den zuletzt gemeldeten Stand (damit nur echte Änderungen in die Warteschlange kommen)
function rollen_tabelle(): void
{
    static $fertig = false;
    if ($fertig) return;
    $fertig = true;
    db()->exec("CREATE TABLE IF NOT EXISTS kr_rollen_auftraege (
        id INT AUTO_INCREMENT PRIMARY KEY,
        discord_id VARCHAR(32) NOT NULL,
        rolle_id VARCHAR(32) NOT NULL,
        rolle VARCHAR(20) NOT NULL,
        aktion VARCHAR(10) NOT NULL,
        status VARCHAR(10) NOT NULL DEFAULT 'offen',
        versuche INT NOT NULL DEFAULT 0,
        letzter_fehler VARCHAR(255) NULL,
        geaendert DATETIME NOT NULL,
        UNIQUE KEY uq_rolle (discord_id, rolle_id),
        KEY idx_status (status)
    ) DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_rollen_stand (
        discord_id VARCHAR(32) NOT NULL,
        rolle_id VARCHAR(32) NOT NULL,
        vergeben TINYINT(1) NOT NULL,
        PRIMARY KEY (discord_id, rolle_id)
    ) DEFAULT CHARSET=utf8mb4");
}

// Einen Rollenauftrag in die Warteschlange legen, aber nur wenn sich der Soll-Zustand gegenüber dem letzten Stand ändert.
function rollen_auftrag(string $discordId, string $rolleName, string $roleId, bool $vergeben, bool $erzwingen = false): void
{
    rollen_tabelle();
    if (!$erzwingen) {
        $st = db()->prepare('SELECT vergeben FROM kr_rollen_stand WHERE discord_id = ? AND rolle_id = ?');
        $st->execute([$discordId, $roleId]);
        $alt = $st->fetchColumn();
        // Unbekannter Stand und "entfernen": nichts zu tun, sonst würde für jedes Konto jede Rolle eingereiht
        if ($alt === false ? !$vergeben : ((int)$alt === (int)$vergeben)) return;
    }

    db()->prepare('INSERT INTO kr_rollen_stand (discord_id, rolle_id, vergeben) VALUES (?, ?, ?)
                   ON DUPLICATE KEY UPDATE vergeben = VALUES(vergeben)')
        ->execute([$discordId, $roleId, $vergeben ? 1 : 0]);
    db()->prepare("INSERT INTO kr_rollen_auftraege (discord_id, rolle_id, rolle, aktion, status, versuche, geaendert)
                   VALUES (?, ?, ?, ?, 'offen', 0, NOW())
                   ON DUPLICATE KEY UPDATE aktion = VALUES(aktion), status = 'offen', versuche = 0,
                                           letzter_fehler = NULL, geaendert = NOW()")
        ->execute([$discordId, $roleId, $rolleName, $vergeben ? 'vergeben' : 'entfernen']);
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
    foreach (KR_DISCORD_ROLLEN as $name => $roleId) {
        rollen_auftrag($discordId, $name, $roleId, false);
    }
}

// Rollen nach Verknüpfung und Badges eines Profils abgleichen
function discord_rollen_sync(string $profilKey, bool $erzwingen = false): void
{
    $discordId = discord_id_fuer($profilKey);
    if ($discordId === null) return; // ohne Discord-Verknüpfung keine Rollen

    $badges = user_badges($profilKey);

    $verknuepft = [];
    foreach (linked_logins($profilKey) as $lk) {
        foreach (KR_VERKNUEPFT_ROLLEN as $anbieter) {
            if (str_starts_with($lk, $anbieter . '_')) $verknuepft[] = $anbieter;
        }
    }

    $soll = [
        'verifiziert' => true,
        'discord'     => true,
        // Google und Vector nur mit Badge, die übrigen Anbieter reicht die Verknüpfung
        'google'      => in_array('google', $badges, true) && in_array('google', $verknuepft, true),
        'vector'      => in_array('vector', $badges, true) && in_array('vector', $verknuepft, true),
        'teacher'     => in_array('teacher', $badges, true),
        'vip'         => in_array('vip', $badges, true),
        'premium'     => in_array('premium', $badges, true),
    ];
    foreach (['epic', 'tiktok', 'steam', 'spotify', 'facebook', 'github', 'twitch'] as $anbieter) {
        $soll[$anbieter] = in_array($anbieter, $verknuepft, true);
    }
    foreach (KR_DISCORD_ROLLEN as $name => $roleId) {
        rollen_auftrag($discordId, $name, $roleId, (bool)$soll[$name], $erzwingen);
    }
}
