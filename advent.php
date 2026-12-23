<?php
require_once __DIR__ . '/tz_lib.php';
// Version 1.13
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

// Türchen richten sich nach dem Tag in der Zeitzone des Nutzers
$heute = new DateTime('now', kr_tz_user());
$jahr = (int)$heute->format('Y');
$monat = (int)$heute->format('n');
$tagHeute = (int)$heute->format('j');
$advent_aktiv = $monat === 12;

// Nachholen dürfen Premium-Nutzer sowie VIP, Developer und Admins
function advent_nachholen_erlaubt(string $userKey): bool
{
    if (premium_active($userKey) || auth_is_admin()) return true;
    $badges = user_badges($userKey);
    return in_array('vip', $badges, true) || in_array('developer', $badges, true);
}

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
    // Verpasste Türchen dürfen Premium, VIP, Developer und Admins nachholen, zukünftige nie
    $nachholen = $advent_aktiv && advent_nachholen_erlaubt($me);
    if ($tag < 1 || $tag > 24 || $tag > $tagHeute || ($tag < $tagHeute && !$nachholen)) {
        $msg = 'Dieses Türchen kannst du nur am jeweiligen Tag öffnen.';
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
                coins_buchen($me, 500, 'Adventskalender 24', 'advent-' . $jahr . '-24');
                $msg = "Türchen 24: Sternenhimmel-Design, das Badge 🏅 Wochenheld, 3 Tage Premium, 500 Coins 🪙 und ein eigener Titel! 🎉";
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
            if ($tag < $tagHeute) {
                $msg = 'Nachgeholt: ' . $msg;
            }
            // Alle 24 geöffnet: Krone
            $alle = db()->prepare('SELECT COUNT(*) FROM kr_advent_claims WHERE user_key = ? AND jahr = ?');
            $alle->execute([$me, $jahr]);
            if ((int)$alle->fetchColumn() === 24) {
                db()->prepare('INSERT IGNORE INTO kr_profil_design (user_key, design) VALUES (?, ?)')->execute([$me, 'krone']);
                $msg .= ' Du hast alle 24 Türchen geöffnet: die Krone 👑!';
                achievement_grant($me, 'tuerchen24');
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

$anzahl = count($offen);

function adv_h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$meineDesigns = user_designs($me);
$hatEigenenTitel = in_array('eigener_titel', $meineDesigns, true);
$aktTitel = user_titel($me) ?? '';
?>
<!DOCTYPE html>
<html lang="de">
<head>
<?= kr_tz_script() ?>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Adventskalender – KittysQuiz</title>
    <link rel="stylesheet" href="/css/base.css?v=1.4">
    <link rel="stylesheet" href="/css/theme.css?v=1">
    <style>
        .advent-msg { text-align: center; margin: 0 0 18px; border: 1px solid rgba(61,219,196,.45); background: linear-gradient(90deg, rgba(61,219,196,.14), rgba(255,209,102,.12)); font-weight: 600; }

        /* Kopfbereich mit Schnee */
        .advent-hero { position: relative; overflow: hidden; text-align: center; padding: 26px 18px 22px; border: 1px solid rgba(255,255,255,.1); border-radius: 20px; background: linear-gradient(160deg, #1b3556, #0e1c30); box-shadow: 0 10px 30px rgba(0,0,0,.3); }
        .advent-hero > *:not(.snow) { position: relative; z-index: 1; }
        .advent-hero h1 { margin: 4px 0 6px; font-size: clamp(24px, 5vw, 34px); }
        .advent-hero h1 span { background: linear-gradient(90deg, #ffd166, #ff6b8a, #3ddbc4); -webkit-background-clip: text; background-clip: text; color: transparent; }
        .advent-hero p { margin: 0 auto; max-width: 520px; }
        .snow { position: absolute; inset: 0; z-index: 0; pointer-events: none; overflow: hidden; }
        .snow i { position: absolute; top: -12px; color: #fff; opacity: .7; font-style: normal; font-size: 14px; animation: schnee linear infinite; }
        @keyframes schnee { to { transform: translateY(260px); } }

        .fortschritt { max-width: 420px; margin: 16px auto 0; }
        .fortschritt-text { font-size: 14px; opacity: .85; margin-bottom: 6px; }
        .fortschritt-bar { height: 12px; border-radius: 99px; background: rgba(255,255,255,.12); overflow: hidden; }
        .fortschritt-bar span { display: block; height: 100%; border-radius: 99px; background: linear-gradient(90deg, #2ecc71, #3ddbc4); transition: width .4s; }

        .legende { display: flex; gap: 16px; flex-wrap: wrap; justify-content: center; font-size: 13px; margin: 18px 0 0; opacity: .9; }
        .lg::before { content: ""; display: inline-block; width: 12px; height: 12px; border-radius: 4px; margin-right: 6px; vertical-align: -1px; background: #25426b; }
        .lg-heute::before { background: #e74c3c; }
        .lg-offen::before { background: #2ecc71; }
        .lg-verpasst::before { background: #4a4f5c; }

        /* Türchen */
        .advent-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(92px, 1fr)); gap: 16px; margin-top: 18px; }
        .advent-grid form { margin: 0; }
        .tuer { position: relative; overflow: hidden; width: 100%; aspect-ratio: 1 / 1; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 4px; padding: 0; border: 2px solid rgba(255,255,255,.14); border-radius: 18px; color: #fff; font: inherit; cursor: pointer; background: linear-gradient(160deg, #25426b, #142742); box-shadow: 0 8px 18px rgba(0,0,0,.35), inset 0 1px 0 rgba(255,255,255,.18); transition: transform .15s, box-shadow .15s; }
        .tuer::before, .tuer::after { content: ""; position: absolute; background: linear-gradient(#ffd166, #f4a300); opacity: .85; }
        .tuer::before { top: 0; bottom: 0; left: 50%; width: 10px; transform: translateX(-50%); }
        .tuer::after { left: 0; right: 0; top: 50%; height: 10px; transform: translateY(-50%); }
        .tuer > * { position: relative; z-index: 1; }
        .tuer-nr { font-size: clamp(20px, 4vw, 28px); font-weight: 800; line-height: 1; padding: 4px 10px; border-radius: 10px; background: rgba(0,0,0,.28); text-shadow: 0 2px 4px rgba(0,0,0,.4); }
        .tuer-zeichen { font-size: 15px; line-height: 1; }
        .tuer:hover:not(:disabled) { transform: translateY(-3px) rotate(-1deg); box-shadow: 0 12px 22px rgba(0,0,0,.4), inset 0 1px 0 rgba(255,255,255,.18); }
        .tuer:focus-visible { outline: 3px solid var(--kr-akzent, #3ddbc4); outline-offset: 3px; }

        .tuer-zu:disabled { cursor: not-allowed; opacity: .7; filter: saturate(.6); }
        .tuer-zu::before, .tuer-zu::after { background: rgba(255,255,255,.14); opacity: 1; }

        .tuer-heute { background: linear-gradient(160deg, #e74c3c, #8e1b12); animation: heute 2s ease-in-out infinite; }
        .tuer-heute:not(:disabled) { cursor: pointer; }
        .tuer-heute:disabled { cursor: default; }
        .tuer-heute::before, .tuer-heute::after { background: linear-gradient(#fff3a0, #ffd166); }
        @keyframes heute { 0%, 100% { box-shadow: 0 0 0 3px rgba(61,219,196,.5), 0 8px 20px rgba(0,0,0,.35); } 50% { box-shadow: 0 0 0 6px rgba(61,219,196,.15), 0 8px 26px rgba(61,219,196,.45); } }

        .tuer-offen { background: linear-gradient(160deg, #2ecc71, #17703d); }
        .tuer-offen:disabled { cursor: default; opacity: 1; }
        .tuer-offen .tuer-zeichen { font-size: 20px; font-weight: 800; }

        .tuer-verpasst { background: linear-gradient(160deg, #4a4f5c, #2b2f38); border-style: dashed; }
        .tuer-verpasst::before, .tuer-verpasst::after { background: rgba(255,255,255,.12); opacity: 1; }
        .tuer-verpasst:disabled { cursor: default; opacity: .5; }

        .advent-titel { margin-top: 22px; }

        @media (prefers-reduced-motion: reduce) {
            .snow i, .tuer-heute { animation: none; }
            .tuer:hover:not(:disabled) { transform: none; }
            .fortschritt-bar span { transition: none; }
        }
        @media (max-width: 520px) {
            .advent-grid { grid-template-columns: repeat(auto-fill, minmax(78px, 1fr)); gap: 12px; }
        }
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

    <section class="advent-hero">
        <div class="snow" aria-hidden="true"><?php for ($i = 0; $i < 12; $i++): ?><i style="left: <?= ($i * 37) % 100 ?>%; animation-duration: <?= 9 + ($i % 5) * 2 ?>s; animation-delay: -<?= $i * 1.7 ?>s"><?= $i % 2 ? '❄' : '✦' ?></i><?php endfor; ?></div>
        <h1>🎄 Adventskalender <span><?= $jahr ?></span></h1>
        <?php if (!$advent_aktiv): ?>
            <p class="muted">Der Kalender öffnet sich im Dezember. Bis dahin sammelst du schon mal Quiz-Punkte. 🎁</p>
        <?php else: ?>
            <p class="muted">Jeden Tag ein neues Türchen. Die Belohnungen sind für alle gleich. Wer alle 24 öffnet, bekommt die Krone 👑</p>
        <?php endif; ?>
        <div class="fortschritt">
            <div class="fortschritt-text"><?= $anzahl ?> von 24 Türchen geöffnet</div>
            <div class="fortschritt-bar"><span style="width: <?= round($anzahl / 24 * 100) ?>%"></span></div>
        </div>
    </section>

    <div class="legende">
        <span class="lg">Noch zu</span>
        <span class="lg lg-heute">Heute</span>
        <span class="lg lg-offen">Geöffnet</span>
        <span class="lg lg-verpasst">Verpasst</span>
    </div>

    <?php $nachholen = $advent_aktiv && advent_nachholen_erlaubt($me); ?>
    <?php if ($nachholen): ?>
        <p class="muted">Verpasste Türchen dieses Dezembers kannst du nachholen.</p>
    <?php endif; ?>
    <div class="advent-grid">
        <?php for ($t = 1; $t <= 24; $t++):
            // Heute ist offen. Verpasste Türchen nur mit Premium, zukünftige nie
            $erlaubt = $advent_aktiv && ($t === $tagHeute || ($nachholen && $t < $tagHeute));
            $gezogen = in_array($t, $offen, true);
            $heuteTuer = $advent_aktiv && $t === $tagHeute;
            $verpasst = $advent_aktiv && $t < $tagHeute && !$gezogen;
            if ($gezogen)       { $status = 'offen';    $zeichen = '✓';  $label = 'geöffnet'; }
            elseif ($heuteTuer) { $status = 'heute';    $zeichen = '🎁'; $label = 'heute offen'; }
            elseif ($verpasst && $nachholen) { $status = 'verpasst'; $zeichen = '↺'; $label = 'nachholen'; }
            elseif ($verpasst)  { $status = 'verpasst'; $zeichen = '–';  $label = 'verpasst'; }
            else                { $status = 'zu';       $zeichen = '🔒'; $label = 'noch zu'; }
        ?>
            <form method="post">
                <input type="hidden" name="tag" value="<?= $t ?>">
                <button class="tuer tuer-<?= $status ?>" type="submit" aria-label="Türchen <?= $t ?>, <?= $label ?>" <?= (!$erlaubt || $gezogen) ? 'disabled' : '' ?>>
                    <span class="tuer-nr"><?= $t ?></span>
                    <span class="tuer-zeichen" aria-hidden="true"><?= $zeichen ?></span>
                </button>
            </form>
        <?php endfor; ?>
    </div>

    <?php if ($hatEigenenTitel): ?>
    <section class="card advent-titel">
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
<!-- Version 1.8 -->
