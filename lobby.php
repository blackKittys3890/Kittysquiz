<?php
require_once __DIR__ . '/tz_lib.php';
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

// Version 3.89
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/prefs_lib.php';
require_once __DIR__ . '/referral_lib.php';
require_once __DIR__ . '/achievements_lib.php';
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/packs_lib.php';
kr_lang();

// Empfehlung verknüpfen, sobald der Nutzer angemeldet ist
if (!empty($_SESSION['discord_user']) && !is_guest()) referral_attach((string)$_SESSION['discord_user']['id']);

// Gäste: stehen sie in einem Raum, geht es direkt dorthin. Sonst sehen sie die Lobby mit Raum-Beitritt.
$gast = is_guest();
if ($gast) {
    $back = (string)($_SESSION['guest_room_page'] ?? '');
    if ($back !== '' && $back !== 'lobby.php') { header('Location: ' . $back); exit; }
}

remember_restore();
if (!$gast) require_email();

$user = $_SESSION['discord_user'] ?? null;
if ($user && !$gast) tagesbonus_einloesen((string)$user['id']);
if (!$user) {
    header('Location: index.php');
    exit;
}
$me = $user['id'];

// Lehrkräfte sehen den Gast-Link
$st = db()->prepare('SELECT is_teacher FROM kr_profiles WHERE user_key = ?');
$st->execute([$me]);
$isTeacher = (int)$st->fetchColumn() === 1;

// Letzter Lobby-Besuch merken (für die Admin-Suche)
if (!empty($me) && !is_guest()) {
    db()->prepare('UPDATE kr_profiles SET last_seen_at = NOW() WHERE user_key = ?')->execute([$me]);
}

// Gastdaten aufräumen: Gäste ohne Aktivität seit 6 Stunden werden aus den Räumen entfernt
db()->prepare("DELETE FROM kr_room_players WHERE LEFT(discord_id, 6) = 'guest_' AND last_seen < NOW() - INTERVAL 6 HOUR")->execute();

// Eigenen Raum-Code dürfen nur Admins und Devs festlegen
$darfEigenenCode = false;
if (!$gast && !empty($user['id'])) {
    $darfEigenenCode = auth_is_admin();
    if (!$darfEigenenCode) {
        $rc = db()->prepare("SELECT 1 FROM kr_roles WHERE user_key = ? AND role = 'developer'");
        $rc->execute([(string)$user['id']]);
        $darfEigenenCode = (bool)$rc->fetchColumn();
    }
}
$codeFehler = '';

// Raum erstellen
if (!$gast && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create') {
    $code = strtoupper(substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 6));
    $eigen = strtoupper(trim((string)($_POST['eigener_code'] ?? '')));
    if ($eigen !== '' && $darfEigenenCode) {
        if (!preg_match('/^[A-Z0-9]{4,8}$/', $eigen)) {
            $codeFehler = t('lobby.eigener_code_format');
        } else {
            $vorhanden = db()->prepare('SELECT 1 FROM kr_rooms WHERE code = ?');
            $vorhanden->execute([$eigen]);
            if ($vorhanden->fetchColumn()) {
                $codeFehler = t('lobby.eigener_code_belegt');
            } else {
                $code = $eigen;
            }
        }
    }
    if ($codeFehler === '') {
        db()->prepare('INSERT INTO kr_rooms (code, host_id) VALUES (?, ?)')->execute([$code, $me]);
        achievement_check_rooms($me);
        header('Location: /modes/board/board.php?code=' . $code);
        exit;
    }
}

// Räume laden, bei denen der Host dabei ist
$stmt = db()->prepare('SELECT code, created_at FROM kr_rooms WHERE host_id = ? ORDER BY created_at DESC');
$stmt->execute([$me]);
$myRooms = $stmt->fetchAll();

// Benachrichtigungen (Glocke): offene Freundschaftsanfragen, weitere Arten können hier ergänzt werden
$notes = [];
$friendList = [];
try {
    $st = db()->prepare('SELECT k.requester, p.display_name, p.handle FROM kr_friends k
                         LEFT JOIN kr_profiles p ON p.user_key COLLATE utf8mb4_unicode_ci = k.requester COLLATE utf8mb4_unicode_ci
                         WHERE (k.user_a = ? OR k.user_b = ?) AND k.status = ? AND k.requester <> ?
                         ORDER BY k.id DESC LIMIT 20');
    $st->execute([$me, $me, 'pending', $me]);
    foreach ($st->fetchAll() as $n) {
        $notes[] = ['text' => 'Freundschaftsanfrage von ' . ($n['display_name'] ?: 'Spieler')
            . ($n['handle'] ? ' (@' . $n['handle'] . ')' : ''), 'href' => '/profile/freunde.php'];
    }

    // Raum-Einladungen von Freunden
    $st = db()->prepare('SELECT i.room_code, r.mode, p.display_name FROM kr_room_invites i
                         JOIN kr_rooms r ON r.code = i.room_code
                         LEFT JOIN kr_profiles p ON p.user_key COLLATE utf8mb4_unicode_ci = i.from_key COLLATE utf8mb4_unicode_ci
                         WHERE i.to_key = ? ORDER BY i.id DESC LIMIT 10');
    $st->execute([$me]);
    $pages = ['points' => '/modes/board/board.php', 'hearts' => '/modes/herzen/herzen.php',
              'last_man_standing' => '/modes/last_man_standing/lms.php',
              'eingestuhlt' => '/modes/eingestuhlt/eingestuhlt.php', 'dumm_drauf' => '/modes/dumm_drauf/dumm_drauf.php',
              'aktivitaet' => '/modes/aktivitaet/raum.php', 'higher_lower' => '/modes/higher_lower/raum.php', 'werwolf' => '/modes/werwolf/werwolf.php', 'stadt_land_fluss' => '/modes/stadt_land_fluss/slf.php', 'montagsmaler' => '/modes/montagsmaler/mm.php', 'wuerde_eher' => '/modes/wuerde_eher/wuerde_eher.php', 'zwei_wahrheiten' => '/modes/zwei_wahrheiten/zwl.php', 'kategorien_bombe' => '/modes/kategorien_bombe/kb.php', 'imposter' => '/modes/imposter/imp.php', 'stadt_land_luege' => '/modes/stadt_land_luege/slg.php', 'schaetz_imposter' => '/modes/schaetz_imposter/sch.php', 'meinungs_imposter' => '/modes/meinungs_imposter/mei.php', 'emoji_erklaerer' => '/modes/emoji_erklaerer/emo.php', 'stille_post' => '/modes/stille_post/sp.php', 'speed_kopie' => '/modes/speed_kopie/sk.php', 'codenames' => '/modes/codenames/codenames.php'];
    foreach ($st->fetchAll() as $inv) {
        $page = $pages[(string)($inv['mode'] ?? 'points')] ?? '/modes/board/board.php';
        $notes[] = ['text' => ($inv['display_name'] ?: 'Ein Freund') . ' lädt dich in Raum ' . $inv['room_code'] . ' ein',
                    'href' => $page . '?code=' . urlencode($inv['room_code'])];
    }
    // Freunde für die Einladung im Raum
    $st = db()->prepare("SELECT user_a, user_b FROM kr_friends WHERE (user_a = ? OR user_b = ?) AND status = 'accepted'");
    $st->execute([$me, $me]);
    foreach ($st->fetchAll() as $fr) {
        $fk = $fr['user_a'] === $me ? $fr['user_b'] : $fr['user_a'];
        $pst = db()->prepare('SELECT display_name, handle FROM kr_profiles WHERE user_key = ?');
        $pst->execute([$fk]);
        $pp = $pst->fetch() ?: [];
        $friendList[] = ['key' => $fk, 'name' => trim((string)($pp['display_name'] ?? '')) ?: 'Spieler'];
    }
} catch (Throwable $e) {
    $notes = []; // Tabellen fehlen noch, Lobby bleibt trotzdem benutzbar
}
?>

<!DOCTYPE html>
<html lang="<?= kr_lang() ?>">
<head><?php require_once __DIR__ . "/seo_lib.php"; ks_pwa_head(); ?>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars(t('lobby.titel')) ?> – <?= APP_NAME ?></title>
    <link rel="stylesheet" href="/css/base.css?v=1.4">
    <link rel="stylesheet" href="/css/lobby.css?v=1.1">
    <link rel="stylesheet" href="/css/theme.css?v=1">
    <style>
        .advent-big { display: block; text-align: center; margin: 0 0 18px; padding: 22px 16px; border-radius: var(--kr-radius, 16px); font-size: 26px; font-weight: 800; color: #fff; text-decoration: none; background: linear-gradient(135deg, #c0392b, #2e8b57); box-shadow: 0 8px 24px rgba(0,0,0,.35); }
        .advent-big:hover { filter: brightness(1.08); text-decoration: none; }
        body.bg_schneenacht { background: linear-gradient(180deg, #1b3556, #0e1c30) !important; }
        body.bg_lebkuchen { background: linear-gradient(160deg, #5a2e16, #2a140a) !important; }
        body.bg_nacht { background: radial-gradient(circle at 20% 20%, #1d2a6b, #0b0f2a 70%) !important; }
        body.bg_tannen { background: linear-gradient(160deg, #0f3d2a, #0a2418) !important; }
        body.bg_schneefall { background: linear-gradient(180deg, #243b5e, #0b1626) !important; }
        body.bg_kerzen { background: radial-gradient(circle at 50% 110%, #5a2a0a, #1a0c05 70%) !important; }
        body.bg_sternschnuppe { background: linear-gradient(180deg, #0b0f2a, #1d1040) !important; }
        body.bg_lichterkette { background: linear-gradient(160deg, #2a0f2a, #0c1830) !important; }
        /* Hintergrund-Effekte: liegen hinter den Inhalten */
        body[class*="bg_"] .page { position: relative; z-index: 1; }
        body[class*="bg_"]::before, body[class*="bg_"]::after { content: ''; position: fixed; inset: 0; pointer-events: none; z-index: 0; }
        body.bg_schneenacht::before, body.bg_schneefall::before { background-image: radial-gradient(circle, #fff 1.5px, transparent 2px), radial-gradient(circle, #fff 1px, transparent 1.5px); background-size: 60px 60px, 35px 35px; background-position: 0 0, 10px 20px; opacity: .8; animation: schnee 9s linear infinite; }
        body.bg_schneefall::before { animation-duration: 4s; }
        body.bg_tannen::before { background: radial-gradient(circle at 80% 20%, rgba(140,255,190,.12), transparent 50%); }
        body.bg_nacht::before { background-image: radial-gradient(circle, #fff 1px, transparent 1.5px), radial-gradient(circle, #ffe9a8 1px, transparent 1.5px); background-size: 120px 120px, 200px 180px; background-position: 0 0, 50px 70px; animation: funkeln 4s ease-in-out infinite alternate; }
        body.bg_sternschnuppe::before { background-image: radial-gradient(circle, #fff 1px, transparent 1.5px); background-size: 150px 150px; opacity: .7; }
        body.bg_sternschnuppe::after { width: 160px; height: 2px; top: 10%; left: -200px; background: linear-gradient(90deg, transparent, #fff); border-radius: 2px; box-shadow: 0 0 8px #fff; transform: rotate(25deg); opacity: 0; animation: stern 6s ease-in infinite; }
        body.bg_kerzen::before { background: radial-gradient(ellipse at 50% 100%, rgba(255,160,60,.45), transparent 60%); animation: flacker 2.4s ease-in-out infinite; }
        body.bg_lichterkette::before { background-image: radial-gradient(circle, #ff5c7a 4px, transparent 6px), radial-gradient(circle, #ffd166 4px, transparent 6px), radial-gradient(circle, #6ee7b7 4px, transparent 6px); background-size: 140px 140px, 140px 140px, 140px 140px; background-position: 0 0, 46px 46px, 92px 92px; opacity: .55; animation: blinken 3s ease-in-out infinite; }
        @keyframes schnee { to { background-position: 60px 120px, 45px 55px; } }
        @keyframes funkeln { from { opacity: .35; } to { opacity: 1; } }
        @keyframes flacker { 0%, 100% { opacity: .7; transform: scale(1); } 30% { opacity: 1; transform: scale(1.03); } 60% { opacity: .8; transform: scale(.99); } }
        @keyframes stern { 0% { left: -200px; top: 10%; opacity: 0; } 5% { opacity: 1; } 12% { left: 110%; top: 45%; opacity: 0; } 100% { left: 110%; opacity: 0; } }
        @keyframes blinken { 0%, 100% { opacity: .25; } 50% { opacity: .75; } }
        @media (prefers-reduced-motion: reduce) { body[class*="bg_"]::before, body[class*="bg_"]::after { animation: none !important; } }
        .advent-titel { display: block; font-size: 12px; color: #ffe27a; font-weight: 700; }
        .bell { position: relative; display: inline-block; margin-right: 8px; }
        .bell summary { list-style: none; cursor: pointer; }
        .bell summary::-webkit-details-marker { display: none; }
        .bell-btn { position: relative; display: inline-flex; align-items: center; justify-content: center; width: 38px; height: 38px; border-radius: 50%; background: var(--card); color: inherit; }
        .bell-count { position: absolute; top: -4px; right: -4px; min-width: 18px; height: 18px; padding: 0 5px; border-radius: 9px; background: var(--pink); color: #fff; font-size: 12px; font-weight: 700; line-height: 18px; text-align: center; }
        .bell-menu { position: absolute; right: 0; top: 46px; z-index: 50; min-width: 260px; max-width: 85vw; padding: 10px; border-radius: 14px; background: var(--card-strong, #fff); box-shadow: 0 8px 24px rgba(0, 0, 0, .25); display: flex; flex-direction: column; gap: 4px; }
        .bell-menu a { padding: 8px; border-radius: 8px; color: inherit; text-decoration: none; }
        .bell-menu a:hover { background: rgba(0, 0, 0, .06); }
        .top-icon { display: inline-flex; align-items: center; justify-content: center; width: 38px; height: 38px; border-radius: 50%; background: var(--card); color: inherit; text-decoration: none; font-size: 18px; margin-right: 8px; transition: transform .15s ease; }
        .top-icon { position: relative; transition: transform .2s ease, box-shadow .2s ease; }
        .top-icon span { display: inline-block; }
        .top-icon:hover, .top-icon:focus-visible { transform: translateY(-3px) scale(1.12); box-shadow: 0 0 0 3px rgba(61, 220, 151, .45), 0 8px 20px rgba(0, 0, 0, .3); }
        .top-icon:hover span, .top-icon:focus-visible span { animation: wiggle .5s ease; }
        .top-icon::after { content: attr(data-label); position: absolute; top: 46px; left: 50%; transform: translateX(-50%) translateY(-6px) scale(.85); opacity: 0; pointer-events: none; white-space: nowrap; padding: 6px 10px; border-radius: 10px; background: #1b1530; color: #fff; font-size: 13px; font-weight: 600; box-shadow: 0 6px 16px rgba(0, 0, 0, .35); transition: opacity .2s ease, transform .2s ease; z-index: 60; }
        .top-icon:hover::after, .top-icon:focus-visible::after { opacity: 1; transform: translateX(-50%) translateY(0) scale(1); }
        @keyframes wiggle { 0%, 100% { transform: rotate(0); } 25% { transform: rotate(-14deg); } 75% { transform: rotate(14deg); } }
        @media (max-width: 600px) {
            .top-icon { width: 34px; height: 34px; font-size: 16px; margin-right: 4px; }
            .top-icon::after { top: 40px; font-size: 12px; }
            .nav-grid { grid-template-columns: 1fr 1fr; }
            .nav-tile { padding: 12px; font-size: 14px; }
            .bell-menu { min-width: 220px; right: -40px; }
            .topbar { gap: 8px; margin-bottom: 16px; }
            .topbar .brand { font-size: 20px; }
            .topbar .who { gap: 6px; flex-wrap: wrap; justify-content: center; width: 100%; }
            .top-icon { width: 32px; height: 32px; font-size: 15px; margin-right: 0; }
            .bell-btn { width: 32px; height: 32px; }
        }
        .menu-sub { grid-column: 1 / -1; margin: 14px 0 0; font-size: 13px; letter-spacing: .06em; text-transform: uppercase; opacity: .65; }
        .menu-title { margin: 30px 0 12px; font-size: 14px; letter-spacing: .08em; text-transform: uppercase; opacity: .7; }
        .nav-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 12px; }
        .nav-tile { display: flex; align-items: center; gap: 12px; padding: 14px 16px; border-radius: 16px; background: var(--card); color: inherit; text-decoration: none; font-weight: 600; box-shadow: 0 4px 14px rgba(0, 0, 0, .15); transition: transform .15s ease, box-shadow .15s ease; }
        .nav-tile:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(0, 0, 0, .25); }
        .nav-icon { font-size: 22px; line-height: 1; width: 36px; height: 36px; display: inline-flex; align-items: center; justify-content: center; border-radius: 10px; background: rgba(255, 255, 255, .08); flex-shrink: 0; }
        .menu-btn { width: 38px; height: 38px; border-radius: 50%; border: 0; background: var(--card); color: inherit; font-size: 20px; cursor: pointer; }
        .kr-drawer { position: fixed; top: 0; left: 0; bottom: 0; width: min(300px, 85vw); overflow-y: auto; transform: translateX(-105%); transition: transform .25s ease, width .25s ease; z-index: 300; background: #241a48; color: #fff; padding: 16px; box-shadow: 8px 0 24px rgba(0, 0, 0, .35); box-sizing: border-box; }
        .kr-collapse { display: none; background: none; border: 0; color: inherit; font-size: 18px; line-height: 1; cursor: pointer; padding: 4px; }
        .kr-drawer.open { transform: none; }
        .kr-drawer-back { position: fixed; inset: 0; background: rgba(0, 0, 0, .45); z-index: 250; }
        .drawer-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; }
        .drawer-close { background: none; border: 0; color: inherit; font-size: 28px; line-height: 1; cursor: pointer; }
        .drawer-title { font-size: 12px; text-transform: uppercase; letter-spacing: .05em; opacity: .65; margin: 14px 0 6px; }
        .drawer-group { display: flex; flex-direction: column; gap: 6px; }
        .raum-karte h2 { font-size: 18px; margin: 0 0 8px; }
        .raum-trenner { border: 0; border-top: 1px solid rgba(255, 255, 255, .15); margin: 14px 0; }
        .drawer-link { display: flex; align-items: center; gap: 10px; padding: 10px 12px; border-radius: 12px; background: rgba(255, 255, 255, .07); color: inherit; text-decoration: none; }
        .drawer-link:hover { background: rgba(255, 255, 255, .14); }
        .drawer-link span:first-child { width: 24px; text-align: center; }
        body { padding-bottom: 110px; }
        @media (min-width: 900px) {
            .menu-btn, .drawer-close, .kr-drawer-back { display: none !important; }
            .kr-drawer { transform: none; width: 230px; box-shadow: 8px 0 24px rgba(0, 0, 0, .2); }
            .kr-collapse { display: inline-block; }
            body { padding-left: 250px; transition: padding-left .25s ease; }
            .kr-drawer.collapsed { width: 72px; padding: 16px 10px; }
            .kr-drawer.collapsed .drawer-title, .kr-drawer.collapsed .drawer-head strong { display: none; }
            .kr-drawer.collapsed .drawer-link { font-size: 0; justify-content: center; padding: 10px 0; }
            .kr-drawer.collapsed .drawer-link span:first-child { font-size: 18px; width: auto; }
            .kr-drawer.collapsed .drawer-head { justify-content: center; }
            body.kr-collapsed { padding-left: 92px; }
        }
    </style>
<?php echo prefs_script_tag(); ?>
</head>
<?php
$kos = kosmetik_aktiv((string)$user['id']);
$lobbyBg = $kos['hintergrund'] ?? '';
$nameFarbe = $kos['farbe'] ? ADVENT_NAMENSFARBEN[$kos['farbe']]['color'] : null;
$hatKrone = in_array('krone', user_designs((string)$user['id']), true);
?>
<body class="<?= $gast ? 'gast ' : '' ?><?= htmlspecialchars((string)$lobbyBg) ?>">
<?php if (!empty($_SESSION['begruessung'])): $bg = htmlspecialchars((string)$_SESSION['begruessung'], ENT_QUOTES, 'UTF-8'); unset($_SESSION['begruessung']); ?>
<div id="begruessung" style="position:fixed;top:16px;left:50%;transform:translateX(-50%);z-index:9999;background:#2c1f55;color:#fff;padding:12px 20px;border-radius:14px;box-shadow:0 6px 20px rgba(0,0,0,.35);font-weight:bold;max-width:90%;text-align:center"><?= htmlspecialchars(t('lobby.begruessung', ['name' => $bg])) ?></div>
<script>setTimeout(() => { const b = document.getElementById('begruessung'); if (b) b.remove(); }, 4000);</script>
<?php endif; ?>
<div class="page">
<?php if ($gast): ?>
<style>
    .gast .top-icon, .gast .bell, .gast .advent-big, .gast .packs-lobby,
    .gast .stack > section.card:first-child, .gast .grid > section.card,
    .gast .menu-title, .gast .nav-grid, .gast .drawer-nav, .gast .drawer-shop { display: none !important; }
</style>
<p class="card msg" style="margin-bottom:18px;">Du spielst als Gast. Du kannst einem Raum mit Code beitreten. <a class="btn btn-small" href="logout.php">Doch anmelden?</a></p>
<?php endif; ?>
<?php
// Einmalige Abfrage nach dem Anmelden: Farbenblind-Modus und Vorlesen
$prefs = $gast ? null : prefs_get((string)$user['id']);
if ($prefs && !$prefs['gefragt']): ?>
<section class="card" id="prefsFrage" style="margin-bottom:18px;">
    <h2><?= htmlspecialchars(t('prefs.frage_titel')) ?></h2>
    <p class="muted"><?= htmlspecialchars(t('prefs.frage_text')) ?></p>
    <form method="post" action="/prefs_save.php" class="invite-form">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars(prefs_csrf()) ?>">
        <input type="hidden" name="zurueck" value="/lobby.php">
        <label><input type="checkbox" name="farbenblind"> <?= htmlspecialchars(t('prefs.farbenblind')) ?></label>
        <label><input type="checkbox" name="vorlesen"> <?= htmlspecialchars(t('prefs.vorlesen')) ?></label>
        <button type="submit" class="btn btn-block"><?= htmlspecialchars(t('prefs.speichern')) ?></button>
        <button type="button" class="btn grey btn-block" id="prefsSpaeter"><?= htmlspecialchars(t('prefs.spaeter')) ?></button>
    </form>
</section>
<script>
    document.getElementById('prefsSpaeter')?.addEventListener('click', () => {
        document.getElementById('prefsFrage').remove();
    });
</script>
<?php endif; ?>

    <header class="topbar">
        <div class="brand"><?php if (file_exists(__DIR__ . '/img/logo.png')): ?><img src="/img/logo.png" alt="" class="logo-img logo-img-small"><?php endif; ?><span><?= APP_NAME ?></span></div>
        <div class="who">
            <details class="bell">
                <summary class="bell-btn" aria-label="<?= htmlspecialchars(t('lobby.benachrichtigungen')) ?>">
                    <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg>
                    <?php if ($notes): ?><span class="bell-count"><?= count($notes) ?></span><?php endif; ?>
                </summary>
                <div class="bell-menu">
                    <?php if (!$notes): ?><p class="muted"><?= htmlspecialchars(t('lobby.keine_benachrichtigungen')) ?></p><?php endif; ?>
                    <?php foreach ($notes as $t): ?>
                        <a href="<?= htmlspecialchars($t['href']) ?>"><?= htmlspecialchars($t['text']) ?></a>
                    <?php endforeach; ?>
                </div>
            </details>
            <span class="name"<?= $nameFarbe ? ' style="color:' . $nameFarbe . '"' : '' ?>><?= htmlspecialchars($user['name'] ?? $user['username'] ?? '') ?><?= $hatKrone ? ' 👑' : '' ?><?php $advTitel = advent_titel((string)$user['id']); if ($advTitel): ?><small class="advent-titel"><?= htmlspecialchars($advTitel) ?></small><?php endif; ?></span>
            <button type="button" class="menu-btn" id="krMenuBtn" aria-controls="krDrawer" aria-expanded="false" aria-label="<?= kr_lang() === 'en' ? 'Menu' : 'Menü' ?>">☰</button>
        </div>
    </header>
    <div class="kr-drawer-back" id="krDrawerBack" hidden></div>
<?php
require_once __DIR__ . '/meldungen_lib.php';
$istDev = false;
if ($user && !$gast) {
    try {
        $rs = db()->prepare("SELECT 1 FROM kr_roles WHERE user_key = ? AND role = 'developer'");
        $rs->execute([(string)$user['id']]);
        $istDev = (bool)$rs->fetchColumn();
    } catch (Throwable $e) {
        $istDev = false;
    }
}
$istAdmin = auth_is_admin();
$darfPruefen = meldung_darf_pruefen();
$istTeam = $istDev || $istAdmin || $darfPruefen;
$hatLokal = false;
if ($user && !$gast) {
    $stL = db()->prepare("SELECT 1 FROM kr_links WHERE profile_key = ? AND login_key LIKE 'local_%'");
    $stL->execute([(string)$user['id']]);
    $hatLokal = (bool)$stL->fetchColumn();
}
?>
    <aside class="kr-drawer" id="krDrawer" aria-label="Menü">
        <?php $bubbleInDrawer = true; require_once __DIR__ . '/profile_bubble.php'; ?>
        <div class="drawer-head"><strong><?= APP_NAME ?></strong><button type="button" class="kr-collapse" id="krCollapse" aria-label="<?= kr_lang() === 'en' ? 'Collapse menu' : 'Menü einklappen' ?>" title="<?= kr_lang() === 'en' ? 'Collapse menu' : 'Menü einklappen' ?>">⇤</button><button type="button" class="drawer-close" id="krDrawerClose" aria-label="<?= kr_lang() === 'en' ? 'Close' : 'Schließen' ?>">×</button></div>
        <div class="drawer-group drawer-nav">
            <?php foreach ([
                ['/ideen.php', '💡', 'lobby.nav.ideen'],
                ['/scoreboard.php', '🏆', 'lobby.nav.scoreboard'],
                ['/profile/freunde.php', '👥', 'lobby.nav.freunde'],
                ['/updates/updates.php', '📖', 'lobby.nav.blog'],
                ['/shared/fragen/fragen.php', '📚', 'lobby.nav.kategorien'],
                ['/turnier.php', '🏆', 'lobby.nav.turnier'],
                ['/hilfe.php', '❓', 'lobby.nav.hilfe'],
                ['/raetsel_des_tages.php', '🧩', 'lobby.nav.raetsel'],
                ['verfuegbarkeit.php', '📅', 'lobby.nav.verfuegbarkeit'],
            ] as [$href, $icon, $key]): ?>
                <a class="drawer-link" href="<?= $href ?>"><span><?= $icon ?></span><?= htmlspecialchars(t($key)) ?></a>
            <?php endforeach; ?>
        </div>
        <div class="drawer-title"><?= kr_lang() === 'en' ? 'Games' : 'Spiele' ?></div>
        <div class="drawer-group">
            <a class="drawer-link" href="/couch/index.php"><span>🛋️</span><?= kr_lang() === 'en' ? 'Couch games' : 'Couch-Spiele' ?></a>
            <a class="drawer-link drawer-shop" href="/shop.php"><span>🪙</span>Shop<?= ($user && !$gast) ? ' · ' . (int)coins_stand((string)$user['id']) . ' Coins' : '' ?></a>
        </div>
<?php if ($isTeacher): ?>
        <div class="drawer-title"><?= kr_lang() === 'en' ? 'Teacher' : 'Lehrer' ?></div>
        <div class="drawer-group">
            <a class="drawer-link" href="/lehrer.php"><span>🎓</span><?= kr_lang() === 'en' ? 'Teacher tools' : 'Lehrer-Funktionen' ?></a>
        </div>
<?php endif; ?>
<?php if ($istTeam): ?>
        <div class="drawer-title">Team</div>
        <div class="drawer-group">
            <a class="drawer-link" href="/team.php"><span>🛡️</span>Team-Funktionen</a>
        </div>
<?php endif; ?>
        <div class="drawer-title">Content Creator</div>
        <div class="drawer-group">
            <a class="drawer-link" href="/social.php?lang=<?= kr_lang() ?>" target="_blank" rel="noopener"><span>💬</span><?= kr_lang() === 'en' ? 'Our social team' : 'Unser Social Team' ?></a>
        </div>
        <div class="drawer-title"><?= kr_lang() === 'en' ? 'Account' : 'Konto' ?></div>
        <div class="drawer-group">
            <?php if ($user && !$gast): ?>
                <a class="drawer-link" href="/melden.php"><span>🚩</span><?= htmlspecialchars(t('lobby.melden')) ?></a>
            <?php endif; ?>
            <?php if ($hatLokal || str_starts_with((string)$me, 'local_')): ?>
                <a class="drawer-link" href="/2fa_setup.php"><span>🔐</span><?= kr_lang() === 'en' ? 'Two-factor settings' : '2FA-Einstellungen' ?></a>
            <?php endif; ?>
            <a class="drawer-link" href="logout.php"><span>🚪</span><?= htmlspecialchars(t('lobby.abmelden')) ?></a>
        </div>
    </aside>
<script>
(function () {
    const b = document.getElementById('krMenuBtn'), d = document.getElementById('krDrawer');
    const bg = document.getElementById('krDrawerBack'), x = document.getElementById('krDrawerClose');
    if (!b || !d) return;
    const setz = (v) => { d.classList.toggle('open', v); bg.hidden = !v; b.setAttribute('aria-expanded', v ? 'true' : 'false'); };
    b.addEventListener('click', () => setz(!d.classList.contains('open')));
    bg.addEventListener('click', () => setz(false));
    x.addEventListener('click', () => setz(false));
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') setz(false); });

    // Einklappen (nur Desktop): merkt sich die Wahl im Browser
    const c = document.getElementById('krCollapse');
    const setzEingeklappt = (v) => {
        d.classList.toggle('collapsed', v);
        document.body.classList.toggle('kr-collapsed', v);
        c.textContent = v ? '⇥' : '⇤';
        try { localStorage.setItem('krMenuEingeklappt', v ? '1' : '0'); } catch (e) {}
    };
    if (c) {
        c.addEventListener('click', () => setzEingeklappt(!d.classList.contains('collapsed')));
        let gemerkt = null;
        try { gemerkt = localStorage.getItem('krMenuEingeklappt'); } catch (e) {}
        if (gemerkt === '1' && window.matchMedia('(min-width: 900px)').matches) setzEingeklappt(true);
    }
})();
</script>

    <?php if (!empty($_GET['msg'])): ?><div class="card msg" style="margin-bottom:18px;"><?= htmlspecialchars($_GET['msg']) ?></div><?php endif; ?>

    <div id="rejoin" class="banner">
        <span id="rejoinText" class="banner-text"></span>
        <button id="rejoinBtn" class="btn btn-pink btn-small" type="button"><?= htmlspecialchars(t('lobby.wieder_beitreten')) ?></button>
        <button id="rejoinX" class="btn btn-ghost btn-small" type="button" title="<?= htmlspecialchars(t('lobby.ausblenden')) ?>">×</button>
    </div>

    <?php $jetztBerlin = new DateTime('now', kr_tz_user()); if ((int)$jetztBerlin->format('n') === 12 && (int)$jetztBerlin->format('j') <= 28): ?>
    <a class="advent-big" href="/advent.php"><?= kr_lang() === 'en' ? '🎄 Advent calendar · Open a door' : '🎄 Adventskalender · Türchen öffnen' ?></a>
    <?php endif; ?>
<p style="text-align:center;margin:8px 0;"><a class="btn btn-ghost btn-small" href="/couch/index.php">🛋️ <?= kr_lang() === 'en' ? 'Couch games' : 'Couch-Spiele' ?></a></p>
<p style="text-align:center;margin:4px 0;"><button id="app-installieren" class="btn btn-ghost btn-small" type="button" style="display:none;">📲 App installieren</button><span id="app-hinweis-ios" style="display:none;font-size:13px;">Auf dem iPhone: Teilen-Symbol antippen und „Zum Home-Bildschirm“ wählen.</span></p>
<script src="/js/app_installieren.js?v=1"></script>

    <?php $lobbyPacks = pack_liste(); $modiNamen = hs_mode_labels(); ?>
    <?php if ($lobbyPacks): ?>
    <section class="packs-lobby">
        <h2>Packs</h2>
        <style>
            .packs-lobby { margin: 16px 0; }
            .pack-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 12px; }
            .pack-karte { background: rgba(20,10,40,0.6); border: 2px solid #7b2ff7; border-radius: 12px; padding: 12px; }
            .pack-karte summary { cursor: pointer; font-weight: bold; list-style: none; }
            .pack-karte .chips { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
            .pack-karte .chip { background: #3b2a6b; border-radius: 999px; padding: 3px 9px; font-size: 13px; }
            .pack-karte .beschr { font-size: 14px; opacity: 0.85; margin: 6px 0 0; }
        </style>
        <div class="pack-grid">
            <?php foreach ($lobbyPacks as $p): ?>
                <details class="pack-karte">
                    <summary><?= htmlspecialchars((string)$p['name']) ?></summary>
                    <?php if ($p['beschreibung'] !== ''): ?><p class="beschr"><?= htmlspecialchars((string)$p['beschreibung']) ?></p><?php endif; ?>
                    <?php if ($p['modes']): ?>
                        <div class="chips">
                            <?php foreach ($p['modes'] as $m): ?><span class="chip"><?= htmlspecialchars($modiNamen[$m] ?? $m) ?></span><?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($p['kategorien']): ?>
                        <div class="chips">
                            <?php foreach ($p['kategorien'] as $k): ?><span class="chip">📂 <?= htmlspecialchars($k) ?></span><?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </details>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

    <div class="grid">

        <section class="card raum-karte">
            <h2><?= htmlspecialchars(t('lobby.neuer_raum')) ?></h2>
            <form method="post">
                <input type="hidden" name="action" value="create">
                <?php if ($darfEigenenCode): ?>
                    <input type="text" name="eigener_code" maxlength="8" placeholder="<?= htmlspecialchars(t('lobby.eigener_code_platz')) ?>" style="margin-bottom:8px">
                <?php endif; ?>
                <?php if ($codeFehler !== ''): ?>
                    <div style="color:#c0392b; margin-bottom:8px"><?= htmlspecialchars($codeFehler) ?></div>
                <?php endif; ?>
                <button type="submit" class="btn btn-block"><?= htmlspecialchars(t('lobby.raum_gruenden')) ?></button>
            </form>
            <hr class="raum-trenner">
            <h2><?= htmlspecialchars(t('lobby.beitreten_titel')) ?></h2>
            <form method="get" action="/modes/board/board.php" class="join-row">
                <input type="text" name="code" placeholder="<?= htmlspecialchars(t('lobby.code_platzhalter')) ?>" maxlength="8" required>
                <button type="submit" class="btn btn-pink"><?= htmlspecialchars(t('lobby.beitreten')) ?></button>
            </form>
        </section>

        <section class="card">
            <h2><?= htmlspecialchars(t('lobby.meine_raeume')) ?></h2>
            <?php if (!$myRooms): ?>
                <p class="muted"><?= htmlspecialchars(t('lobby.keine_raeume')) ?></p>
            <?php else: ?>
                <div class="room-list">
                    <?php foreach ($myRooms as $r): ?>
                        <div class="room">
                            <div>
                                <div class="code"><?= htmlspecialchars($r['code']) ?></div>
                                <div class="date"><?= htmlspecialchars(t('lobby.erstellt_am', ['datum' => kr_zeit($r['created_at'])])) ?></div>
                            </div>
                            <a href="/modes/board/board.php?code=<?= htmlspecialchars($r['code']) ?>" class="btn btn-small"><?= htmlspecialchars(t('lobby.oeffnen')) ?></a>
                            <form method="post" action="/raum_loeschen.php" class="inline" onsubmit="return confirm('<?= htmlspecialchars(t('lobby.loeschen_frage'), ENT_QUOTES) ?>');">
                                <input type="hidden" name="code" value="<?= htmlspecialchars($r['code']) ?>">
                                <button type="submit" class="btn btn-ghost btn-small"><?= htmlspecialchars(t('lobby.loeschen')) ?></button>
                            </form>
                        </div>
                        <details class="invite-box">
                            <summary><?= htmlspecialchars(t('lobby.einladen')) ?></summary>
                            <?php if ($friendList): ?>
                            <form method="post" action="/invite/invite_friends.php" class="invite-form">
                                <input type="hidden" name="code" value="<?= htmlspecialchars($r['code']) ?>">
                                <?php foreach ($friendList as $fr): ?>
                                    <label class="friend-pick"><input type="checkbox" name="friends[]" value="<?= htmlspecialchars($fr['key']) ?>"> <?= htmlspecialchars($fr['name']) ?></label>
                                <?php endforeach; ?>
                                <button type="submit" class="btn btn-small"><?= htmlspecialchars(t('lobby.freunde_einladen')) ?></button>
                            </form>
                            <?php endif; ?>
                            <form method="post" action="/invite/invite.php" class="invite-form">
                                <input type="hidden" name="code" value="<?= htmlspecialchars($r['code']) ?>">
                                <textarea name="emails" rows="2" placeholder="<?= htmlspecialchars(t('lobby.mails_platzhalter')) ?>" required></textarea>
                                <select name="mode">
                                    <option value="invite"><?= htmlspecialchars(t('lobby.jetzt_einladen')) ?></option>
                                    <option value="remind"><?= htmlspecialchars(t('lobby.erinnerung')) ?></option>
                                </select>
                                <input type="datetime-local" name="remind_at" aria-label="<?= htmlspecialchars(t('lobby.termin_aria')) ?>">
                                <button type="submit" class="btn btn-small"><?= htmlspecialchars(t('lobby.senden')) ?></button>
                                <span class="muted"><?= htmlspecialchars(t('lobby.mail_limit')) ?></span>
                            </form>
                        </details>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

    </div>

</div>

<footer class="site-footer"><a href="/impressum.php">Impressum</a> · <a href="/datenschutz.php"><?= htmlspecialchars(t('lobby.datenschutz')) ?></a> · <a href="https://whydonate.com/fundraising/kittysquiz" target="_blank" rel="noopener">❤️ <?= htmlspecialchars(t('lobby.unterstuetzen')) ?></a></footer>

<script>
(function () {
    const PAGES = {
        points: '/modes/board/board.php',
        hearts: '/modes/herzen/herzen.php',
        last_man_standing: '/modes/last_man_standing/lms.php',
        eingestuhlt: '/modes/eingestuhlt/eingestuhlt.php',
        dumm_drauf: '/modes/dumm_drauf/dumm_drauf.php',
        werwolf: '/modes/werwolf/werwolf.php',
        aktivitaet: '/modes/aktivitaet/raum.php',
        higher_lower: '/modes/higher_lower/raum.php',
        stadt_land_fluss: '/modes/stadt_land_fluss/slf.php',
        codenames: '/modes/codenames/codenames.php',
        montagsmaler: '/modes/montagsmaler/mm.php',
        wuerde_eher: '/modes/wuerde_eher/wuerde_eher.php',
        zwei_wahrheiten: '/modes/zwei_wahrheiten/zwl.php',
        kategorien_bombe: '/modes/kategorien_bombe/kb.php'
    };
    const box = document.getElementById('rejoin');
    let data = null;
    try { data = JSON.parse(localStorage.getItem('kr_last_room') || 'null'); } catch (e) {}
    if (!data || !data.code || Date.now() - data.t > 24 * 3600 * 1000) return;

    const clear = () => { localStorage.removeItem('kr_last_room'); box.style.display = 'none'; };
    document.getElementById('rejoinText').textContent = 'Du warst zuletzt in Raum ' + data.code + '.';
    document.getElementById('rejoinX').onclick = clear;
    box.style.display = 'flex';

    document.getElementById('rejoinBtn').onclick = async () => {
        try {
            const res = await fetch('/api/room_mode.php?code=' + encodeURIComponent(data.code), { cache: 'no-store' });
            if (!res.ok) { clear(); alert('Dieser Raum existiert nicht mehr.'); return; }
            const j = await res.json();
            location.href = (PAGES[j.mode] || PAGES.points) + '?code=' + encodeURIComponent(data.code);
        } catch (e) {
            alert('Verbindungsfehler, bitte nochmal versuchen.');
        }
    };
})();
</script>
<script src="/js/cookie-hinweis.js?v=2"></script>
<script src="/js/bigtext.js"></script>
<?php if (empty($bubbleInDrawer)) { require_once __DIR__ . '/profile_bubble.php'; } ?>
<script>
// Kurzer Ton beim Drüberfahren (und Antippen) eines Icons. Schaltbar über die Sound-Einstellung (kr_sound).
(function () {
    var ctx = null;
    function blip() {
        if (localStorage.getItem('kr_sound') === '0') return;
        try {
            ctx = ctx || new (window.AudioContext || window.webkitAudioContext)();
            if (ctx.state === 'suspended') ctx.resume();
            var t = ctx.currentTime;
            var o = ctx.createOscillator();
            var g = ctx.createGain();
            o.type = 'sine';
            o.frequency.setValueAtTime(660, t);
            o.frequency.exponentialRampToValueAtTime(990, t + 0.08);
            g.gain.setValueAtTime(0.0001, t);
            g.gain.exponentialRampToValueAtTime(0.12, t + 0.01);
            g.gain.exponentialRampToValueAtTime(0.0001, t + 0.12);
            o.connect(g);
            g.connect(ctx.destination);
            o.start(t);
            o.stop(t + 0.13);
        } catch (e) { /* Ton blockiert: ignorieren */ }
    }
    document.querySelectorAll('.top-icon').forEach(function (el) {
        el.addEventListener('pointerenter', blip);
        el.addEventListener('focus', blip);
    });
})();
</script>
</body>
</html>
<!-- Version 3.57 -->