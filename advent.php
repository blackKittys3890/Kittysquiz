<?php
// Version 1.7
// Adventskalender: jeden Tag im Dezember ein Türchen. Belohnungen: Premium-Tage oder ein Sonder-Badge.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/referral_lib.php';
require_once __DIR__ . '/achievements_lib.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
if (is_guest()) { header('Location: /lobby.php'); exit; }
$me = (string)$user['id'];

// Belohnung je Tag (fest, damit alle gleich viel bekommen)
function advent_reward(int $tag): array
{
    if ($tag === 24) return ['typ' => 'paket'];
    if ($tag % 6 === 0) return ['typ' => 'badge', 'code' => array_keys(ADVENT_BADGES)[($tag / 6 - 1) % count(ADVENT_BADGES)]];
    if ($tag % 4 === 0) return ['typ' => 'farbe', 'code' => array_keys(ADVENT_NAMENSFARBEN)[array_search($tag, [4, 8, 16, 20], true)]];
    if ($tag % 2 === 0) return ['typ' => 'design', 'code' => array_keys(ADVENT_DESIGNS)[array_search($tag, [2, 10, 14, 22], true)]];
    if (in_array($tag, [5, 11, 17, 23], true)) return ['typ' => 'premium', 'tage' => 1];
    if ($tag % 2 === 1) return ['typ' => 'hintergrund', 'code' => array_keys(ADVENT_LOBBY_BGS)[array_search($tag, [1, 3, 7, 9, 13, 15, 19, 21], true)]];
    return ['typ' => 'nichts'];
}

$jahr = (int)(new DateTime('now', new DateTimeZone('Europe/Berlin')))->format('Y');
$heute = new DateTime('now', new DateTimeZone('Europe/Berlin'));
$monat = (int)$heute->format('n');
$tagHeute = (int)$heute->format('j');
$advent_aktiv = $monat === 12;

$msg = '';
// Eigener Titel speichern (nur mit Design „eigener_titel“)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['titel_speichern'])) {
    $t = mb_substr(trim(strip_tags((string)($_POST['titel'] ?? ''))), 0, 20);
    if (in_array('eigener_titel', user_designs($me), true)) {
        if ($t === '') {
            db()->prepare('DELETE FROM kr_user_titel WHERE user_key = ?')->execute([$me]);
            $msg = 'Titel entfernt.';
        } else {
            db()->prepare('INSERT INTO kr_user_titel (user_key, titel) VALUES (?, ?) ON DUPLICATE KEY UPDATE titel = VALUES(titel)')->execute([$me, $t]);
            $msg = 'Titel gespeichert.';
        }
    } else {
        $msg = 'Dafür brauchst du erst das Türchen 24.';
    }
    header('Location: /advent.php?msg=' . urlencode($msg));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $advent_aktiv) {
    $tag = (int)($_POST['tag'] ?? 0);
    if ($tag < 1 || $tag > 24 || $tag > $tagHeute) {
        $msg = 'Dieses Türchen ist noch zu.';
    } else {
        $st = db()->prepare('INSERT IGNORE INTO kr_advent_claims (user_key, jahr, tag) VALUES (?, ?, ?)');
        $st->execute([$me, $jahr, $tag]);
        if ($st->rowCount() === 1) {
            $r = advent_reward($tag);
            if ($r['typ'] === 'premium') {
                premium_add_days($me, $r['tage']);
                $msg = "Türchen $tag: ein Tag Premium! 💎";
            } elseif (in_array($r['typ'], ['design', 'farbe'], true)) {
                db()->prepare('INSERT IGNORE INTO kr_profil_design (user_key, design) VALUES (?, ?)')->execute([$me, $r['code']]);
                $info = ADVENT_DESIGNS[$r['code']] ?? ADVENT_NAMENSFARBEN[$r['code']];
                $msg = "Türchen $tag: {$info['name']}! ✨";
            } elseif ($r['typ'] === 'paket') {
                db()->prepare('INSERT IGNORE INTO kr_profil_design (user_key, design) VALUES (?, ?)')->execute([$me, 'sternenhimmel']);
                db()->prepare('INSERT IGNORE INTO kr_profil_design (user_key, design) VALUES (?, ?)')->execute([$me, 'eigener_titel']);
                db()->prepare('INSERT IGNORE INTO kr_user_badges (user_key, badge_code) VALUES (?, ?)')->execute([$me, 'wochenheld']);
                premium_add_days($me, 3);
                $msg = "Türchen 24: Sternenhimmel-Design, das Badge 🏅 Wochenheld, 3 Tage Premium und ein eigener Titel! 🎉";
            } elseif ($r['typ'] === 'hintergrund') {
                db()->prepare('INSERT IGNORE INTO kr_profil_design (user_key, design) VALUES (?, ?)')->execute([$me, $r['code']]);
                $bg = ADVENT_LOBBY_BGS[$r['code']];
                $msg = "Türchen $tag: der Lobby-Hintergrund {$bg['name']}! 🖼️";
            } elseif ($r['typ'] === 'nichts') {
                $msg = "Türchen $tag: diesmal kein Geschenk, aber vielleicht beim nächsten! 🕯️";
            } else {
                db()->prepare('INSERT IGNORE INTO kr_user_badges (user_key, badge_code) VALUES (?, ?)')->execute([$me, $r['code']]);
                $b = ADVENT_BADGES[$r['code']];
                $msg = "Türchen $tag: das Badge {$b['icon']} {$b['name']}! 🎉";
            }
            // Alle 24 geöffnet: Krone
            $alle = db()->prepare('SELECT COUNT(*) FROM kr_advent_claims WHERE user_key = ? AND jahr = ?');
            $alle->execute([$me, $jahr]);
            if ((int)$alle->fetchColumn() === 24) {
                db()->prepare('INSERT IGNORE INTO kr_profil_design (user_key, design) VALUES (?, ?)')->execute([$me, 'krone']);
                $msg .= ' Du hast alle 24 Türchen geöffnet: die Krone 👑!';
            }
        } else {
            $msg = 'Dieses Türchen hast du schon geöffnet.';
        }
    }
    header('Location: /advent.php?msg=' . urlencode($msg));
    exit;
}
if (isset($_GET['msg'])) $msg = (string)$_GET['msg'];

$st = db()->prepare('SELECT tag FROM kr_advent_claims WHERE user_key = ? AND jahr = ?');
$st->execute([$me, $jahr]);
$offen = array_map('intval', array_column($st->fetchAll(), 'tag'));

function adv_h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$meineDesigns = user_designs($me);
$hatEigenenTitel = in_array('eigener_titel', $meineDesigns, true);
$aktTitel = user_titel($me) ?? '';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Adventskalender – KittysRätsel</title>
    <link rel="stylesheet" href="/css/base.css?v=1.4">
    <link rel="stylesheet" href="/css/theme.css?v=1">
    <style>
        .advent-head { text-align: center; }
        .advent-head h1 { margin: 4px 0 6px; }
        .advent-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(96px, 1fr)); gap: 14px; margin-top: 18px; }
        .tuer { aspect-ratio: 1 / 1; border: none; border-radius: var(--kr-radius, 16px); background: var(--kr-karte, rgba(255,255,255,.08)); color: #fff; font-size: 28px; font-weight: 800; cursor: pointer; box-shadow: 0 6px 16px rgba(0,0,0,.3); transition: transform .1s; }
        .tuer:hover:not(:disabled) { transform: translateY(-2px); }
        .tuer.offen-tuer { background: #2ecc71; color: #0d3b1f; }
        .tuer.heute { outline: 3px solid var(--kr-akzent, #3ddbc4); outline-offset: 2px; }
        .tuer:disabled { opacity: .4; cursor: not-allowed; }
        .advent-msg { text-align: center; margin-bottom: 18px; }
    </style>
</head>
<body>
<div class="page">

    <header class="topbar">
        <div class="brand"><span>🎄 Adventskalender</span></div>
        <div class="who">
            <a class="btn btn-ghost btn-small" href="/lobby.php">← Zur Lobby</a>
        </div>
    </header>

    <?php if ($msg): ?><div class="card msg advent-msg"><?= adv_h($msg) ?></div><?php endif; ?>

    <section class="card advent-head">
        <h1>Adventskalender <?= $jahr ?></h1>
        <?php if (!$advent_aktiv): ?>
            <p class="muted">Der Kalender öffnet sich im Dezember. Bis dahin sammelst du schon mal Quiz-Punkte. 🎁</p>
        <?php else: ?>
            <p class="muted">Jeden Tag ein neues Türchen. Die Belohnungen sind für alle gleich.</p>
        <?php endif; ?>
    </section>

    <div class="advent-grid">
        <?php for ($t = 1; $t <= 24; $t++):
            $erlaubt = $advent_aktiv && $t <= $tagHeute;
            $gezogen = in_array($t, $offen, true);
            $heuteTuer = $advent_aktiv && $t === $tagHeute;
        ?>
            <form method="post" style="margin:0">
                <input type="hidden" name="tag" value="<?= $t ?>">
                <button class="tuer <?= $gezogen ? 'offen-tuer' : '' ?> <?= $heuteTuer ? 'heute' : '' ?>" type="submit" <?= (!$erlaubt || $gezogen) ? 'disabled' : '' ?>>
                    <?= $gezogen ? '✓' : $t ?>
                </button>
            </form>
        <?php endfor; ?>
    </div>

    <?php if ($hatEigenenTitel): ?>
    <section class="card" style="margin-top:18px">
        <h2>Dein eigener Titel</h2>
        <form method="post" style="display:flex; gap:8px; flex-wrap:wrap">
            <input type="hidden" name="titel_speichern" value="1">
            <input type="text" name="titel" maxlength="20" value="<?= adv_h($aktTitel) ?>" placeholder="z. B. Keksmeister" style="flex:1; min-width:180px">
            <button class="btn btn-small" type="submit">Speichern</button>
        </form>
        <p class="muted">Max. 20 Zeichen. Leer speichern, um den Titel zu entfernen.</p>
    </section>
    <?php endif; ?>

</div>
</body>
</html>
<!-- Version 1.7 -->
