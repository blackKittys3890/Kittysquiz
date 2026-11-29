<?php
// Version 1.0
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
    if ($tag % 6 === 0) return ['typ' => 'badge', 'code' => array_keys(ADVENT_BADGES)[($tag / 6 - 1) % count(ADVENT_BADGES)]];
    return ['typ' => 'premium', 'tage' => 1];
}

$jahr = (int)(new DateTime('now', new DateTimeZone('Europe/Berlin')))->format('Y');
$heute = new DateTime('now', new DateTimeZone('Europe/Berlin'));
$monat = (int)$heute->format('n');
$tagHeute = (int)$heute->format('j');
$advent_aktiv = $monat === 12;

$msg = '';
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
            } else {
                db()->prepare('INSERT IGNORE INTO kr_user_badges (user_key, badge_code) VALUES (?, ?)')->execute([$me, $r['code']]);
                $b = ADVENT_BADGES[$r['code']];
                $msg = "Türchen $tag: das Badge {$b['icon']} {$b['name']}! 🎉";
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
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Adventskalender – KittysRätsel</title>
    <style>
        body { margin:0; min-height:100vh; font-family: system-ui, sans-serif; color:#fff; padding:20px; box-sizing:border-box;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); }
        h1 { margin-top:0; }
        .grid { display:grid; grid-template-columns: repeat(auto-fill, minmax(110px, 1fr)); gap:12px; max-width:720px; margin:20px auto; }
        .tuer { border:none; border-radius:14px; padding:18px 6px; font-size:20px; font-weight:bold; color:#fff; cursor:pointer;
            background: rgba(255,255,255,.1); }
        .tuer.offen-tuer { background:#2ecc71; }
        .tuer:disabled { opacity:.45; cursor:not-allowed; }
        .msg { background: rgba(159,240,255,.15); border-radius:12px; padding:12px; max-width:720px; margin:14px auto; text-align:center; }
        .muted { opacity:.75; text-align:center; }
        a { color:#9ff0ff; }
    </style>
</head>
<body>
    <p><a href="/lobby.php">← Zur Lobby</a></p>
    <h1 style="text-align:center">🎄 Adventskalender <?= $jahr ?></h1>
    <?php if ($msg): ?><div class="msg"><?= adv_h($msg) ?></div><?php endif; ?>
    <?php if (!$advent_aktiv): ?>
        <p class="muted">Der Kalender öffnet sich im Dezember. Bis dahin sammelst du schon mal Quiz-Punkte. 🎁</p>
    <?php else: ?>
        <p class="muted">Jeden Tag ein neues Türchen. Die Belohnungen sind für alle gleich.</p>
    <?php endif; ?>
    <div class="grid">
        <?php for ($t = 1; $t <= 24; $t++):
            $erlaubt = $advent_aktiv && $t <= $tagHeute;
            $gezogen = in_array($t, $offen, true);
        ?>
            <form method="post" style="margin:0">
                <input type="hidden" name="tag" value="<?= $t ?>">
                <button class="tuer <?= $gezogen ? 'offen-tuer' : '' ?>" type="submit" <?= (!$erlaubt || $gezogen) ? 'disabled' : '' ?>>
                    <?= $gezogen ? '✓' : $t ?>
                </button>
            </form>
        <?php endfor; ?>
    </div>
</body>
</html>
<!-- Version 1.0 -->
