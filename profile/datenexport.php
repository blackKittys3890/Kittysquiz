<?php
// Version 1.0
// Datenauskunft (Art. 15 und 20 DSGVO): Nutzer fordert seine Daten an, der Link kommt per E-Mail.
// Die Daten werden erst beim Herunterladen aus der Datenbank gelesen, es wird keine Kopie gespeichert.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/invite/mail_helper.php';

const DATENEXPORT_GUELTIG_STUNDEN = 24;

function datenexport_schema(): void
{
    db()->exec("CREATE TABLE IF NOT EXISTS kr_datenexport (
        token_hash CHAR(64) NOT NULL PRIMARY KEY,
        user_key VARCHAR(64) NOT NULL,
        erstellt DATETIME NOT NULL,
        ablauf DATETIME NOT NULL,
        KEY (user_key)
    ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

// Alle Daten zu einem Konto. Geheimnisse (Hashes, Schlüssel) bleiben draußen.
function datenexport_daten(string $key): array
{
    // [Tabelle, SQL-Bedingung, Spalten, die nicht ausgegeben werden]
    $quellen = [
        ['kr_profiles', 'user_key = ?', []],
        ['kr_emails', 'user_key = ?', []],
        ['kr_friends', 'user_a = ? OR user_b = ?', []],
        ['kr_achievements', 'user_key = ?', []],
        ['kr_coins', 'user_key = ?', []],
        ['kr_coin_buchungen', 'user_key = ?', []],
        ['kr_shop_kaeufe', 'user_key = ?', []],
        ['kr_pass_besitz', 'user_key = ?', []],
        ['kr_ausruestung', 'user_key = ?', []],
        ['kr_tagesbonus', 'user_key = ?', []],
        ['kr_user_badges', 'user_key = ?', []],
        ['kr_badge_wahl', 'user_key = ?', []],
        ['kr_badge_einstellung', 'user_key = ?', []],
        ['kr_user_prefs', 'user_key = ?', []],
        ['kr_advent_claims', 'user_key = ?', []],
        ['kr_daily_spiele', 'discord_id = ?', []],
        ['kr_room_players', 'discord_id = ?', []],
        ['kr_altersstatus', 'user_key = ?', ['zustimm_hash', 'widerruf_hash']],
    ];
    $daten = [];
    foreach ($quellen as [$tabelle, $bedingung, $ausblenden]) {
        try {
            $anzahl = substr_count($bedingung, '?');
            $st = db()->prepare("SELECT * FROM $tabelle WHERE $bedingung");
            $st->execute(array_fill(0, $anzahl, $key));
            $zeilen = [];
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $z) {
                foreach ($ausblenden as $spalte) unset($z[$spalte]);
                $zeilen[] = $z;
            }
            $daten[$tabelle] = $zeilen;
        } catch (Throwable $e) {
            $daten[$tabelle] = []; // Tabelle existiert auf diesem Stand noch nicht
        }
    }
    // Anzahl gespeicherter KI-Schlüssel, der Schlüssel selbst bleibt geheim
    try {
        $st = db()->prepare('SELECT COUNT(*) FROM kr_api_keys WHERE user_key = ?');
        $st->execute([$key]);
        $daten['kr_api_keys_anzahl'] = (int)$st->fetchColumn();
    } catch (Throwable $e) {
        $daten['kr_api_keys_anzahl'] = 0;
    }
    return $daten;
}

// Anzeige und Download: ?t=TOKEN zeigt die Daten, ?t=TOKEN&format=json liefert die JSON-Datei
if (isset($_GET['t'])) {
    datenexport_schema();
    $hash = hash('sha256', (string)$_GET['t']);
    $st = db()->prepare('SELECT user_key FROM kr_datenexport WHERE token_hash = ? AND ablauf > NOW()');
    $st->execute([$hash]);
    $zeile = $st->fetch();
    if (!$zeile) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Dieser Link ist abgelaufen oder ungültig. Bitte fordere deine Daten erneut an.');
    }
    $daten = [
        'erstellt_am' => date('Y-m-d H:i:s'),
        'hinweis' => 'Zeitangaben sind in Berliner Zeit gespeichert.',
        'daten' => datenexport_daten((string)$zeile['user_key']),
    ];
    header('Cache-Control: no-store, private');
    header('Referrer-Policy: no-referrer');
    if (($_GET['format'] ?? '') !== 'json') {
        $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
        $tokenQuery = 't=' . rawurlencode((string)$_GET['t']);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Meine Daten – KittysQuiz</title><link rel="stylesheet" href="/css/base.css?v=1.7"></head><body><div class="page">';
        echo '<section class="card"><h1>Deine Daten</h1>';
        echo '<p class="muted">Stand: ' . $h($daten['erstellt_am']) . ' · ' . $h($daten['hinweis']) . '</p>';
        echo '<p><a class="btn btn-small" href="/profile/datenexport.php?' . $h($tokenQuery) . '&amp;format=json">Als JSON-Datei herunterladen</a></p>';
        echo '</section>';
        foreach ($daten['daten'] as $tabelle => $zeilen) {
            if (!is_array($zeilen)) {
                echo '<section class="card"><h2>' . $h($tabelle) . '</h2><p>' . $h($zeilen) . '</p></section>';
                continue;
            }
            echo '<section class="card"><h2>' . $h($tabelle) . '</h2>';
            if (!$zeilen) {
                echo '<p class="muted">Keine Einträge.</p>';
            } else {
                $spalten = array_keys($zeilen[0]);
                echo '<div style="overflow-x:auto"><table><thead><tr>';
                foreach ($spalten as $sp) echo '<th>' . $h($sp) . '</th>';
                echo '</tr></thead><tbody>';
                foreach ($zeilen as $z) {
                    echo '<tr>';
                    foreach ($spalten as $sp) echo '<td>' . $h($z[$sp] ?? '') . '</td>';
                    echo '</tr>';
                }
                echo '</tbody></table></div>';
            }
            echo '</section>';
        }
        echo '</div></body></html>';
        exit;
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="kittysquiz-daten-' . date('Ymd') . '.json"');
    echo json_encode($daten, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

$user = $_SESSION['discord_user'] ?? null;
if (!$user || is_guest()) {
    header('Location: /index.php');
    exit;
}
$key = (string)$user['id'];
datenexport_schema();
if (empty($_SESSION['datenexport_csrf'])) $_SESSION['datenexport_csrf'] = bin2hex(random_bytes(16));
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$meldung = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string)$_SESSION['datenexport_csrf'], (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Ungültige Anfrage.');
    }
    $st = db()->prepare('SELECT COUNT(*) FROM kr_datenexport WHERE user_key = ? AND erstellt > NOW() - INTERVAL 1 DAY');
    $st->execute([$key]);
    $st2 = db()->prepare('SELECT email FROM kr_emails WHERE user_key = ? LIMIT 1');
    $st2->execute([$key]);
    $email = (string)$st2->fetchColumn();
    if ((int)$st->fetchColumn() > 0) {
        $meldung = 'Du hast in den letzten 24 Stunden schon eine Anfrage gestellt. Bitte prüfe dein Postfach.';
    } elseif ($email === '') {
        $meldung = 'Für deinen Account ist keine E-Mail-Adresse hinterlegt. Bitte zuerst eine E-Mail-Adresse setzen.';
    } else {
        $token = bin2hex(random_bytes(32));
        $ablauf = date('Y-m-d H:i:s', time() + DATENEXPORT_GUELTIG_STUNDEN * 3600);
        db()->prepare('INSERT INTO kr_datenexport (token_hash, user_key, erstellt, ablauf) VALUES (?, ?, NOW(), ?)')
            ->execute([hash('sha256', $token), $key, $ablauf]);
        $url = 'https://kittysquiz.app/profile/datenexport.php?t=' . $token;
        $name = (string)($user['name'] ?? $user['username'] ?? '');
        $text = "Hallo" . ($name !== '' ? " $name" : '') . ",\n\n"
              . "du hast bei KittysQuiz eine Kopie deiner gespeicherten Daten angefordert.\n\n"
              . "Hier kannst du sie ansehen und als JSON-Datei herunterladen:\n$url\n\n"
              . "Der Link ist " . DATENEXPORT_GUELTIG_STUNDEN . " Stunden gültig. Gib ihn bitte nicht weiter, denn er gibt Zugriff auf deine Daten.\n\n"
              . "Hast du diese Anfrage nicht gestellt, kannst du diese Mail ignorieren. Fragen? https://kittysquiz.app/kontakt.php\n";
        if (send_app_mail($email, 'Deine Daten bei KittysQuiz', $text)) {
            $meldung = 'Der Link zu deinen Daten ist unterwegs an deine E-Mail-Adresse.';
        } else {
            $meldung = 'Die E-Mail konnte nicht verschickt werden. Bitte versuche es später noch einmal.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <title>Meine Daten – KittysQuiz</title>
    <link rel="stylesheet" href="/css/base.css?v=1.7">
</head>
<body>
<div class="page">
    <p><a href="/profile/index.php">← Zurück zum Profil</a></p>
    <section class="card">
        <h1>Meine Daten herunterladen</h1>
        <p class="muted">Wir schicken dir einen Link an deine E-Mail-Adresse. Über den Link lädst du eine JSON-Datei mit den Daten herunter, die wir zu deinem Konto gespeichert haben. Der Link ist 24 Stunden gültig. Du kannst höchstens einmal pro Tag eine Anfrage stellen.</p>
        <?php if ($meldung): ?><div class="card msg"><?= $h($meldung) ?></div><?php endif; ?>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= $h($_SESSION['datenexport_csrf']) ?>">
            <button type="submit" class="btn btn-block">Link per E-Mail anfordern</button>
        </form>
    </section>
</div>
</body>
</html>
