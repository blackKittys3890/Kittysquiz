<?php
// Version 1.0
// Meldungen prüfen: für Admins und Moderatoren (Rolle moderator). Gelöscht wird automatisch nach 30 Tagen.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/meldungen_lib.php';

function am_h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
if (!meldung_darf_pruefen()) { http_response_code(403); exit('Nur für Admins und Moderatoren.'); }
if (empty($_SESSION['am_csrf'])) $_SESSION['am_csrf'] = bin2hex(random_bytes(16));

meldung_aufraeumen();

$flash = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['am_csrf'], (string)($_POST['csrf'] ?? ''))) throw new RuntimeException('Sitzung abgelaufen. Bitte Seite neu laden.');
        $id = (int)($_POST['id'] ?? 0);
        $aktion = (string)($_POST['aktion'] ?? '');
        if ($id <= 0) throw new RuntimeException('Ungültige Meldung.');
        if ($aktion === 'erledigt') {
            db()->prepare("UPDATE kr_meldungen SET status = 'erledigt', erledigt_am = NOW(), erledigt_von = ? WHERE id = ?")
                ->execute([(string)$user['id'], $id]);
            $flash = 'Als erledigt markiert.';
        } elseif ($aktion === 'wieder') {
            db()->prepare("UPDATE kr_meldungen SET status = 'offen', erledigt_am = NULL, erledigt_von = NULL WHERE id = ?")
                ->execute([$id]);
            $flash = 'Wieder geöffnet.';
        } elseif ($aktion === 'loeschen') {
            db()->prepare('DELETE FROM kr_meldungen WHERE id = ?')->execute([$id]);
            $flash = 'Meldung gelöscht.';
        } else {
            throw new RuntimeException('Unbekannte Aktion.');
        }
    } catch (Throwable $e) {
        $flash = $e->getMessage();
    }
}

$ansicht = (string)($_GET['ansicht'] ?? 'offen') === 'erledigt' ? 'erledigt' : 'offen';
$st = db()->prepare('SELECT * FROM kr_meldungen WHERE status = ? ORDER BY erstellt DESC, id DESC LIMIT 200');
$st->execute([$ansicht]);
$liste = $st->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Meldungen – KittysQuiz</title>
    <style>
        body { margin: 0; padding: 22px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); }
        a { color: #9ff0ff; }
        .wrap { max-width: 900px; margin: 0 auto; }
        .karte { background: rgba(255,255,255,.07); border-radius: 16px; padding: 16px; margin: 14px 0; line-height: 1.45; }
        .muted { opacity: .7; font-size: 14px; }
        .flash { font-weight: bold; color: #9ff0ff; }
        .auszug { background: rgba(0,0,0,.25); border-radius: 10px; padding: 8px; margin-top: 8px; font-size: 14px; }
        .auszug .gemeldet { background: rgba(255,143,166,.25); border-radius: 6px; }
        .auszug .treffer { color: #7dff9b; }
        button { padding: 6px 12px; border: none; border-radius: 8px; background: #3ddbc4; color: #1d1b3a; font-weight: bold; cursor: pointer; margin: 4px 4px 0 0; }
        button.gefahr { background: #ff8fa6; }
        .tabs a { margin-right: 14px; }
    </style>
</head>
<body>
<div class="wrap">
    <p><a href="/team.php">← Team-Funktionen</a></p>
    <h1>Meldungen</h1>
    <p class="muted">Meldungen werden nach 30 Tagen automatisch gelöscht. Ton und Bild von Sprach- und Videoräumen werden nie gespeichert.</p>
    <p class="tabs">
        <a href="?ansicht=offen">Offen</a>
        <a href="?ansicht=erledigt">Erledigt</a>
    </p>
    <?php if ($flash): ?><p class="flash"><?= am_h($flash) ?></p><?php endif; ?>

    <?php if (auth_is_admin()): ?>
    <?php if (empty($_SESSION['dv_csrf'])) $_SESSION['dv_csrf'] = bin2hex(random_bytes(16)); ?>
    <div class="karte">
        <strong>Moderator-Rolle vergeben</strong>
        <p class="muted">Nur für Admins. Die Nutzer-ID steht im Profil des Kontos (wie in der Meldung unter „Gemeldet von“).</p>
        <form method="post" action="/dev.php">
            <input type="hidden" name="action" value="set_role">
            <input type="hidden" name="csrf" value="<?= am_h($_SESSION['dv_csrf']) ?>">
            <input type="hidden" name="role" value="moderator">
            <input type="text" name="user_key" maxlength="64" placeholder="Nutzer-ID" required>
            <button type="submit">Moderator werden</button>
            <button type="submit" name="remove" value="1" class="gefahr">Rolle entfernen</button>
        </form>
    </div>
    <?php endif; ?>

    <?php if (!$liste): ?>
        <p class="muted">Keine Meldungen in dieser Ansicht.</p>
    <?php endif; ?>

    <?php foreach ($liste as $m): ?>
        <div class="karte">
            <strong><?= $m['kontext'] === 'chat' ? 'Chat-Nachricht' : 'Sprach- bzw. Videoraum' ?></strong>
            · Grund: <?= am_h($m['grund']) ?>
            · <?= am_h($m['erstellt']) ?>
            <?php if ($m['raum_code']): ?> · Raum <?= am_h($m['raum_code']) ?><?php endif; ?>
            <br>
            Gemeldet: <?= am_h($m['gemeldet_name']) ?><?= $m['gemeldet_key'] ? ' (Kennung ' . am_h($m['gemeldet_key']) . ')' : '' ?>
            <br>
            Gemeldet von: <?= am_h($m['melder_key']) ?>
            <?php if ($m['text']): ?>
                <br>Text des Melders: <?= am_h($m['text']) ?>
            <?php endif; ?>

            <?php if ($m['kontext'] === 'chat' && $m['chat_auszug']): ?>
                <div class="auszug">
                    <?php foreach (json_decode($m['chat_auszug'], true) ?: [] as $z): ?>
                        <div class="<?= !empty($z['gemeldet']) ? 'gemeldet' : '' ?> <?= !empty($z['treffer']) ? 'treffer' : '' ?>">
                            <?php if (!empty($z['treffer'])): ?>
                                ✔ <?= am_h($z['name']) ?> hat erraten
                            <?php else: ?>
                                <strong><?= am_h($z['name']) ?>:</strong> <?= am_h($z['text']) ?>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form method="post" style="margin-top:8px">
                <input type="hidden" name="csrf" value="<?= am_h($_SESSION['am_csrf']) ?>">
                <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                <?php if ($ansicht === 'offen'): ?>
                    <button name="aktion" value="erledigt">Erledigt</button>
                <?php else: ?>
                    <button name="aktion" value="wieder">Wieder öffnen</button>
                <?php endif; ?>
                <button name="aktion" value="loeschen" class="gefahr" onclick="return confirm('Meldung endgültig löschen?')">Löschen</button>
            </form>
        </div>
    <?php endforeach; ?>
</div>
</body>
</html>
<!-- Version 1.0 -->
