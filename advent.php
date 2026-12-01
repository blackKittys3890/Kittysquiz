<?php
// Version 1.1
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

</div>
</body>
</html>
<!-- Version 1.1 -->
