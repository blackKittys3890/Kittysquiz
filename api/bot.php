<?php
// Version 1.4
// Schnittstelle für den Discord-Bot. Antwortet nur mit gültigem Bearer-Token (BOT_API_TOKEN).
// Gibt nur Angaben zurück, die der Bot für seine Befehle braucht. Keine E-Mail-Adressen, keine Geheimnisse.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/rate_lib.php';
require_once dirname(__DIR__) . '/coins_lib.php';
require_once dirname(__DIR__) . '/discord_bot_lib.php';
require_once dirname(__DIR__) . '/discord_rollen_lib.php';
require_once dirname(__DIR__) . '/bot_nachrichten_lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function bot_antwort(int $code, array $daten): void
{
    http_response_code($code);
    echo json_encode($daten, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!bot_api_bereit()) bot_antwort(503, ['fehler' => 'nicht_konfiguriert']);

$kopf = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
$token = str_starts_with($kopf, 'Bearer ') ? substr($kopf, 7) : '';
if ($token === '' || !hash_equals(BOT_API_TOKEN, $token)) {
    bot_antwort(401, ['fehler' => 'nicht_berechtigt']);
}
if (!rate_hit('botapi', 600, 60)) bot_antwort(429, ['fehler' => 'zu_viele_anfragen']);

$aktion = (string)($_REQUEST['aktion'] ?? '');

if ($aktion === 'status') {
    // Zu einer Discord-Kennung: ist das Konto verknüpft, Coins, Pass-Stufe und Anzahl Erfolge
    $discordId = (string)($_REQUEST['discord_id'] ?? '');
    if (!ctype_digit($discordId)) bot_antwort(400, ['fehler' => 'ungueltige_kennung']);
    $st = db()->prepare('SELECT profile_key FROM kr_links WHERE login_key = ? UNION SELECT user_key FROM kr_profiles WHERE user_key = ? LIMIT 1');
    $st->execute([$discordId, $discordId]);
    $profil = $st->fetchColumn();
    if (!$profil) bot_antwort(200, ['verknuepft' => false]);
    $profil = (string)$profil;
    $erfolge = db()->prepare('SELECT COUNT(*) FROM kr_achievements WHERE user_key = ?');
    $erfolge->execute([$profil]);
    bot_antwort(200, [
        'verknuepft' => true,
        'coins' => coins_stand($profil),
        'pass_stufe' => pass_stufe($profil),
        'erfolge' => (int)$erfolge->fetchColumn(),
    ]);
}

if ($aktion === 'offen') {
    // Offene Rollenaufträge. Der Bot prüft selbst bei Discord, ob sich etwas ändern muss.
    rollen_tabelle();
    $st = db()->query("SELECT id, discord_id, rolle_id, rolle, aktion, versuche FROM kr_rollen_auftraege
                       WHERE status = 'offen' ORDER BY geaendert, id LIMIT 50");
    bot_antwort(200, ['auftraege' => $st->fetchAll(PDO::FETCH_ASSOC)]);
}

if ($aktion === 'erledigt' || $aktion === 'fehler') {
    // Rückmeldung zu einem Auftrag. Feld alte_aktion = die Aktion, die beim Abholen gemeldet wurde (vergeben/entfernen).
    // Gilt nur, wenn sie noch dieselbe ist.
    $id = (int)($_REQUEST['id'] ?? 0);
    $akt = (string)($_REQUEST['alte_aktion'] ?? '');
    if ($id <= 0 || !in_array($akt, ['vergeben', 'entfernen'], true)) bot_antwort(400, ['fehler' => 'ungueltige_angabe']);
    rollen_tabelle();
    if ($aktion === 'erledigt') {
        $st = db()->prepare("UPDATE kr_rollen_auftraege SET status = 'erledigt', letzter_fehler = NULL
                             WHERE id = ? AND aktion = ? AND status = 'offen'");
        $st->execute([$id, $akt]);
    } else {
        // Nach 5 Fehlversuchen bleibt der Auftrag auf 'fehler' stehen und wird nicht mehr abgeholt
        $grund = mb_substr((string)($_REQUEST['grund'] ?? ''), 0, 255);
        $st = db()->prepare("UPDATE kr_rollen_auftraege
                             SET versuche = versuche + 1, letzter_fehler = ?, status = IF(versuche >= 5, 'fehler', 'offen')
                             WHERE id = ? AND aktion = ? AND status = 'offen'");
        $st->execute([$grund, $id, $akt]);
    }
    bot_antwort(200, ['ok' => true, 'geaendert' => $st->rowCount()]);
}

if ($aktion === 'nachrichten_offen') {
    // Offene Nachrichten für Discord. Kanal-IDs für Deutsch und Englisch gleich mitgeliefert.
    bot_nachricht_tabelle();
    $st = db()->query("SELECT id, typ, titel, text, url FROM kr_bot_nachrichten
                       WHERE status = 'offen' ORDER BY erstellt, id LIMIT 10");
    $liste = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $liste[] = [
            'id' => (int)$r['id'],
            'typ' => $r['typ'],
            'titel' => $r['titel'],
            'text' => $r['text'],
            'url' => $r['url'],
            'kanaele' => KR_BOT_KANAELE[$r['typ']],
            'sprache_quelle' => 'de',
        ];
    }
    bot_antwort(200, ['nachrichten' => $liste]);
}

if ($aktion === 'nachricht_erledigt' || $aktion === 'nachricht_fehler') {
    $id = (int)($_REQUEST['id'] ?? 0);
    if ($id <= 0) bot_antwort(400, ['fehler' => 'ungueltige_angabe']);
    bot_nachricht_tabelle();
    if ($aktion === 'nachricht_erledigt') {
        $st = db()->prepare("UPDATE kr_bot_nachrichten SET status = 'erledigt', letzter_fehler = NULL WHERE id = ? AND status = 'offen'");
        $st->execute([$id]);
    } else {
        $grund = mb_substr((string)($_REQUEST['grund'] ?? ''), 0, 255);
        $st = db()->prepare("UPDATE kr_bot_nachrichten
                             SET versuche = versuche + 1, letzter_fehler = ?, status = IF(versuche >= 5, 'fehler', 'offen')
                             WHERE id = ? AND status = 'offen'");
        $st->execute([$grund, $id]);
    }
    bot_antwort(200, ['ok' => true, 'geaendert' => $st->rowCount()]);
}

if ($aktion === 'nachholen') {
    // Für den Discord-Befehl /nachholen: alle bestehenden Blog-Einträge und umgesetzten Ideen einreihen
    $neu = bot_nachrichten_nachholen();
    bot_antwort(200, ['ok' => true, 'neu_eingereiht' => $neu]);
}

bot_antwort(400, ['fehler' => 'unbekannte_aktion']);
