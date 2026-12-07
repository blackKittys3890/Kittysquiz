<?php
// Version 1.0
// Täglicher Abgleich aller Discord-Rollen, damit z. B. abgelaufenes Premium die Rolle verliert.
// Nur auf der Kommandozeile starten: php /pfad/zu/discord_rollen_abgleich.php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Nur über die Kommandozeile.');
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/discord_rollen_lib.php';

if (!discord_rollen_bereit()) {
    fwrite(STDERR, "DISCORD_GUILD_ID oder DISCORD_BOT_TOKEN fehlen in config.php\n");
    exit(1);
}

// Alle Profile mit einer numerischen Discord-Kennung (direkt oder über eine Verknüpfung)
$profile = db()->query(
    "SELECT user_key FROM kr_profiles WHERE user_key REGEXP '^[0-9]+$'
     UNION
     SELECT profile_key FROM kr_links WHERE login_key REGEXP '^[0-9]+$'"
)->fetchAll(PDO::FETCH_COLUMN);

$n = 0;
foreach (array_unique($profile) as $profilKey) {
    discord_rollen_sync((string)$profilKey);
    $n++;
    usleep(300000); // Discord-Rate-Limit: etwa 3 Profile pro Sekunde
}
echo date('Y-m-d H:i') . " Discord-Rollen abgeglichen: $n Profile\n";
