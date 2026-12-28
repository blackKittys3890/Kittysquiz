<?php
// Version 1.1
// Melden: eine Chat-Nachricht (Montagsmaler) oder eine Person in einem Sprach-/Videoraum.
// Bei Sprache und Video wird nur die Meldung gespeichert, nie Ton oder Bild.
// Bei Chat-Meldungen wird ein kurzer Ausschnitt der Unterhaltung im Raum mitgespeichert.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/meldungen_lib.php';
require_once __DIR__ . '/spieler_id_lib.php';

function md_h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$user = $_SESSION['discord_user'] ?? null;
if (!$user || is_guest()) { header('Location: /index.php'); exit; }
if (empty($_SESSION['md_csrf'])) $_SESSION['md_csrf'] = bin2hex(random_bytes(16));

$typ = (string)($_GET['typ'] ?? 'sprache');
if (!in_array($typ, ['chat', 'sprache'], true)) $typ = 'sprache';
$raumGet = strtoupper(trim((string)($_GET['raum'] ?? '')));
$msgGet = (int)($_GET['msg'] ?? 0);
$personGet = (string)($_GET['person'] ?? '');

$msg = '';
$ok = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['md_csrf'], (string)($_POST['csrf'] ?? ''))) throw new RuntimeException('Sitzung abgelaufen. Bitte Seite neu laden.');
        $typ = (string)($_POST['typ'] ?? '');
        if (!in_array($typ, ['chat', 'sprache'], true)) throw new RuntimeException('Unbekannte Meldung.');
        $grund = (string)($_POST['grund'] ?? '');
        if (!in_array($grund, MELDUNG_GRUENDE, true)) throw new RuntimeException('Bitte einen Grund auswählen.');
        $text = trim((string)($_POST['text'] ?? ''));
        if (mb_strlen($text) > 1000) throw new RuntimeException('Der Text ist zu lang (höchstens 1000 Zeichen).');
        $meinKey = (string)$user['id'];

        if ($typ === 'chat') {
            $raum = strtoupper(trim((string)($_POST['raum'] ?? '')));
            $nachrichtId = (int)($_POST['msg'] ?? 0);
            $st = db()->prepare('SELECT m.id, m.room_id, m.runde, m.discord_id, m.name, m.text, m.treffer
                                 FROM kr_mm_chat m JOIN kr_rooms r ON r.id = m.room_id
                                 WHERE m.id = ? AND r.code = ?');
            $st->execute([$nachrichtId, $raum]);
            $nachricht = $st->fetch(PDO::FETCH_ASSOC);
            if (!$nachricht || $nachricht['treffer']) throw new RuntimeException('Diese Nachricht konnte nicht gefunden werden.');
            if ((string)$nachricht['discord_id'] === $meinKey) throw new RuntimeException('Du kannst deine eigene Nachricht nicht melden.');
            $auszug = meldung_chat_auszug((int)$nachricht['room_id'], (int)$nachricht['runde'], (int)$nachricht['id']);
            meldung_speichern([
                'melder_key' => $meinKey,
                'gemeldet_key' => (string)$nachricht['discord_id'],
                'gemeldet_name' => (string)$nachricht['name'],
                'kontext' => 'chat',
                'raum_code' => $raum,
                'grund' => $grund,
                'text' => $text !== '' ? $text : null,
                'chat_auszug' => json_encode($auszug, JSON_UNESCAPED_UNICODE),
            ]);
        } else {
            $raum = strtoupper(trim((string)($_POST['raum'] ?? '')));
            if ($raum !== '') {
                $st = db()->prepare('SELECT 1 FROM kr_rooms WHERE code = ?');
                $st->execute([$raum]);
                if (!$st->fetchColumn()) throw new RuntimeException('Den Raum gibt es nicht (mehr).');
            }
            $name = trim((string)($_POST['name'] ?? ''));
            if (mb_strlen($name) > 100) throw new RuntimeException('Der Name ist zu lang (höchstens 100 Zeichen).');
            $spielerId = trim((string)($_POST['spieler_id'] ?? ''));
            $gemeldetKey = null;
            if ($spielerId !== '') {
                $gemeldetKey = spieler_key_fuer_id($spielerId);
                if ($gemeldetKey === null) throw new RuntimeException('Diese Spieler-ID gibt es nicht.');
                $st = db()->prepare('SELECT display_name FROM kr_profiles WHERE user_key = ?');
                $st->execute([$gemeldetKey]);
                $anzeige = $st->fetchColumn();
                if ($name === '' && $anzeige) $name = (string)$anzeige;
            }
            if ($name === '') throw new RuntimeException('Bitte die Spieler-ID oder den Namen der Person angeben.');
            if ($gemeldetKey === $meinKey) throw new RuntimeException('Du kannst dich nicht selbst melden.');
            meldung_speichern([
                'melder_key' => $meinKey,
                'gemeldet_key' => $gemeldetKey,
                'gemeldet_name' => $name,
                'kontext' => 'sprache',
                'raum_code' => $raum !== '' ? $raum : null,
                'grund' => $grund,
                'text' => $text !== '' ? $text : null,
                'chat_auszug' => null,
            ]);
        }
        $msg = 'Danke, deine Meldung ist eingegangen. Das Team schaut sie sich an.';
        $ok = true;
    } catch (Throwable $e) {
        $msg = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Melden – <?= md_h(defined('APP_NAME') ? APP_NAME : 'KittysQuiz') ?></title>
    <style>
        body { margin: 0; padding: 22px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); }
        a { color: #9ff0ff; }
        .card { max-width: 620px; margin: 30px auto; background: rgba(255,255,255,.07); border-radius: 22px; padding: 26px; line-height: 1.5; }
        h1 { margin-top: 0; }
        .muted { opacity: .7; font-size: 14px; }
        .flash { font-weight: bold; color: <?= $ok ? '#9ff0ff' : '#ff8fa6' ?>; }
        input[type=text], select, textarea { width: 100%; padding: 10px; border-radius: 10px; border: none; font: inherit; background: #3b2a6b; color: #fff; box-sizing: border-box; margin-top: 6px; }
        textarea { min-height: 110px; }
        label { display: block; margin-top: 12px; }
        button { padding: 10px 16px; border: none; border-radius: 10px; background: #3ddbc4; color: #1d1b3a; font-weight: bold; cursor: pointer; margin-top: 12px; }
    </style>
</head>
<body>
<div class="card">
    <p><a class="btn btn-ghost btn-small" href="/lobby.php">← Zur Lobby</a></p>
    <h1>Melden</h1>

    <?php if ($msg): ?><p class="flash"><?= md_h($msg) ?></p><?php endif; ?>

    <?php if (!$ok): ?>
    <p class="muted">Meldungen helfen uns, KittysQuiz fair und sicher zu halten. Gemeldete Inhalte sehen nur Moderatoren und Admins. Meldungen werden nach 30 Tagen automatisch gelöscht. Sprache und Video werden nie aufgenommen.</p>

    <form method="post">
        <input type="hidden" name="csrf" value="<?= md_h($_SESSION['md_csrf']) ?>">
        <input type="hidden" name="typ" value="<?= md_h($typ) ?>">

        <?php if ($typ === 'chat'): ?>
            <p>Du meldest eine Nachricht aus dem Chat.</p>
            <input type="hidden" name="raum" value="<?= md_h($raumGet) ?>">
            <input type="hidden" name="msg" value="<?= (int)$msgGet ?>">
            <p class="muted">Raum: <?= md_h($raumGet) ?> · Nachricht: <?= (int)$msgGet ?></p>
        <?php else: ?>
            <p>Du meldest eine Person aus einem Sprach- oder Videoraum.</p>
            <label>Spieler-ID der Person (8 Ziffern, steht auf dem Profil)
                <input type="text" name="spieler_id" maxlength="8" pattern="\d{8}" value="">
            </label>
            <label>Oder Name der Person (falls keine ID bekannt ist)
                <input type="text" name="name" maxlength="100" value="<?= md_h($personGet) ?>">
            </label>
            <label>Raumcode (optional)
                <input type="text" name="raum" maxlength="20" value="<?= md_h($raumGet) ?>">
            </label>
        <?php endif; ?>

        <label>Grund
            <select name="grund" required>
                <?php foreach (MELDUNG_GRUENDE as $g): ?>
                    <option value="<?= md_h($g) ?>"><?= md_h($g) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Was ist passiert? (optional)
            <textarea name="text" maxlength="1000"></textarea>
        </label>
        <button type="submit">Absenden</button>
    </form>
    <?php endif; ?>
</div>
</body>
</html>
<!-- Version 1.0 -->
