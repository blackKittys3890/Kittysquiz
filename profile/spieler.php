<?php
// Version 1.18
// Öffentliche Profilseite eines Spielers (nur für angemeldete Nutzer): Name, @-Name, Profilbild, Badges.
// Erfolge folgen später.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';

// Gäste haben keine Profilseiten: zurück in den Raum
if (is_guest()) {
    $back = (string)($_SESSION['guest_room_page'] ?? '');
    header('Location: ' . ($back !== '' ? $back : '/index.php'));
    exit;
}

$me = $_SESSION['discord_user'] ?? null;
if (!$me) { header('Location: /index.php'); exit; }

$handle = strtolower(trim((string)($_GET['handle'] ?? '')));
$p = null;
if ($handle !== '') {
    $st = db()->prepare('SELECT user_key, display_name, handle, avatar, profil_farbe, profil_farbe2 FROM kr_profiles WHERE handle = ?');
    $st->execute([$handle]);
    $p = $st->fetch() ?: null;
}

$isMe   = $p && (string)$p['user_key'] === (string)$me['id'];
$badges = $p ? user_badges((string)$p['user_key']) : [];
$name   = $p ? ($p['display_name'] ?: 'Spieler') : '';
$ausr = $p ? ausruestung((string)$p['user_key']) : [];
// Profilfarbe für alle sichtbar. Farbe 2 gilt nur mit Recht des Profilinhabers (wie im Farbfeld).
$farbe1 = ($p && preg_match('/^#[0-9a-f]{6}$/', (string)($p['profil_farbe'] ?? ''))) ? $p['profil_farbe'] : '#7c3aed';
$farbe2 = ($p && farben_perk((string)$p['user_key']) && preg_match('/^#[0-9a-f]{6}$/', (string)($p['profil_farbe2'] ?? ''))) ? $p['profil_farbe2'] : $farbe1;

// Erfolge aus der Spielhistorie: Runden, Siege und Gesamtpunkte
$achievements = [];
if ($p) {
    $rounds = 0; $wins = 0; $total = 0; $verlauf = [];
    $hs = db()->prepare('SELECT results FROM kr_history WHERE results LIKE ? ORDER BY id DESC');
    $hs->execute(['%"id":"' . addcslashes((string)$p['user_key'], '%_\\') . '"%']);
    foreach ($hs->fetchAll() as $row) {
        $teams = json_decode((string)$row['results'], true) ?: [];
        $max = null;
        foreach ($teams as $t) {
            $max = max($max ?? PHP_INT_MIN, (int)($t['points'] ?? 0));
        }
        foreach ($teams as $t) {
            $inTeam = false;
            foreach (($t['members'] ?? []) as $m) {
                if ((string)($m['id'] ?? '') === (string)$p['user_key']) { $inTeam = true; break; }
            }
            if (!$inTeam) continue;
            $rounds++;
            $pts = (int)($t['points'] ?? 0);
            $total += $pts;
            if ($pts === $max) $wins++;
            $verlauf[] = ['pts' => $pts, 'win' => $pts === $max];
            break;
        }
    }
    $achievements = [
        ['Erste Runde gespielt', $rounds >= 1],
        ['5 Runden gespielt', $rounds >= 5],
        ['20 Runden gespielt', $rounds >= 20],
        ['Erster Sieg', $wins >= 1],
        ['5 Siege', $wins >= 5],
        ['1.000 Punkte gesammelt', $total >= 1000],
        ['10.000 Punkte gesammelt', $total >= 10000],
    ];
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($p ? $name : 'Spieler') ?> – <?= htmlspecialchars(defined('APP_NAME') ? APP_NAME : 'KittysQuiz') ?></title>
    <link rel="stylesheet" href="/css/base.css?v=1.6">
    <link rel="stylesheet" href="/css/lobby.css?v=1.1">
</head>
<body>
<style>body{background:linear-gradient(160deg,<?= htmlspecialchars($farbe1) ?>,<?= htmlspecialchars($farbe2) ?>) fixed !important;min-height:100vh;}</style>
<div class="page">
    <?php if (empty($_GET['embed'])): ?>
    <header class="topbar">
        <div class="brand">Spielerprofil</div>
        <a class="btn btn-ghost btn-small" href="/lobby.php">← Zur Lobby</a>
    </header>
    <?php endif; ?>

    <div class="stack">
        <?php if (!$p): ?>
            <section class="card">
                <h2>Spieler nicht gefunden</h2>
                <p class="muted">Dieses Profil gibt es nicht oder der Benutzername ist falsch.</p>
            </section>
        <?php else: ?>
            <section class="card" style="display:flex;gap:18px;align-items:center;flex-wrap:wrap;background:rgba(255,255,255,.14);border:1px solid rgba(255,255,255,.35);box-shadow:0 10px 30px rgba(0,0,0,.25);">
                <?php if (!empty($p['avatar'])): ?>
                    <img src="<?= htmlspecialchars($p['avatar']) ?>" alt="" style="width:96px;height:96px;border-radius:50%;object-fit:cover;<?= isset($ausr['rahmen']) ? 'box-shadow:0 0 0 4px #ffd23f;' : '' ?>">
                <?php else: ?>
                    <span style="display:inline-block;width:96px;height:96px;border-radius:50%;background:var(--card-strong);text-align:center;line-height:96px;font-size:36px;font-weight:700;"><?= htmlspecialchars(mb_strtoupper(mb_substr($name, 0, 1))) ?></span>
                <?php endif; ?>
                <div>
                    <h2 style="margin:0;"><?= htmlspecialchars($name) ?></h2>
                    <div class="muted">@<?= htmlspecialchars((string)$p['handle']) ?></div>
                    <?php require_once dirname(__DIR__) . '/spieler_id_lib.php'; ?>
                    <div class="muted">Spieler-ID: <?= htmlspecialchars(spieler_id_fuer((string)$p['user_key'])) ?></div>
                    <?php if (isset($ausr['titel']) && isset(TITEL_TEXT[$ausr['titel']])): ?><div style="color:#ffd23f;font-weight:700;"><?= htmlspecialchars(TITEL_TEXT[$ausr['titel']]) ?></div><?php endif; ?>
                    <?php if ($isMe && empty($_GET['embed'])): ?>
                        <p style="margin:10px 0 0;"><a class="btn btn-ghost btn-small" href="/profile/index.php">Mein Profil bearbeiten</a></p>
                    <?php elseif (!$isMe && empty($_GET['embed'])): ?>
                        <p style="margin:10px 0 0;"><a class="btn btn-ghost btn-small" href="/profile/freunde.php?q=<?= urlencode((string)$p['handle']) ?>">Als Freund hinzufügen</a></p>
                    <?php endif; ?>
                </div>
            </section>

            <section class="card">
                <h2>Abzeichen</h2>
                <style>
                    .badge-kachel { text-align:center; width:84px; outline:none; cursor:pointer; }
                    .badge-kachel img { width:72px; height:72px; object-fit:contain; display:block; margin:0 auto; }
                    .badge-kachel .badge-name { display:none; margin-top:6px; font-size:13px; color:#fff; text-shadow:0 1px 3px rgba(0,0,0,.6); }
                    .badge-kachel:hover .badge-name, .badge-kachel:focus .badge-name, .badge-kachel.badge-offen .badge-name { display:block; }
                </style>
                <?php if (!$badges): ?>
                    <p class="muted">Noch keine Abzeichen.</p>
                <?php else: ?>
                    <div style="display:flex;gap:16px;flex-wrap:wrap;">
                        <?php foreach ($badges as $b):
                            // Creator-Badges: Bild oder Vorlage des Creators, Beschriftung mit dem Creator-Namen
                            $istCreator = str_starts_with($b, 'creator:') || str_starts_with($b, 'creator_og:');
                            if ($istCreator) {
                                $cid = (int)substr($b, strpos($b, ':') + 1);
                                $cn = db()->prepare('SELECT name FROM kr_creators WHERE id = ?');
                                $cn->execute([$cid]);
                                $label = (str_starts_with($b, 'creator_og:') ? 'OG: ' : 'Creator: ') . (string)$cn->fetchColumn();
                            } else {
                                $label = KR_BADGE_LABELS[$b] ?? ucfirst($b);
                                $ext = is_file(dirname(__DIR__) . '/img/badges/' . $b . '-badge.svg') ? 'svg' : 'png';
                            }
                        ?>
                            <div class="badge-kachel" tabindex="0">
                                <?php if ($istCreator): ?>
                                    <div style="width:72px;height:72px;display:flex;align-items:center;justify-content:center;margin:0 auto;transform:scale(2.5);"><?= creator_badge_html($cid, str_starts_with($b, 'creator_og:')) ?></div>
                                <?php else: ?>
                                    <img src="<?= htmlspecialchars(badge_override_url($b) ?? ('/img/badges/' . $b . '-badge.' . $ext . '?v=' . (int)@filemtime(dirname(__DIR__) . '/img/badges/' . $b . '-badge.' . $ext))) ?>" alt="<?= htmlspecialchars($label) ?>" style="width:72px;height:72px;object-fit:contain;">
                                <?php endif; ?>
                                <div class="badge-name"><?= htmlspecialchars($label) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <script>
                        // Tippen oder Klicken blendet den Namen ein oder aus (auch ohne Maus)
                        document.querySelectorAll('.badge-kachel').forEach(function (k) {
                            k.addEventListener('click', function () { k.classList.toggle('badge-offen'); });
                        });
                    </script>
                <?php endif; ?>
            </section>

            <section class="card">
                <h2>Statistik</h2>
                <?php $quote = $rounds > 0 ? round($wins * 100 / $rounds) : 0; ?>
                <div style="display:flex;gap:14px;flex-wrap:wrap;margin-bottom:12px;">
                    <div><strong style="font-size:26px;"><?= (int)$rounds ?></strong><div class="muted">Runden</div></div>
                    <div><strong style="font-size:26px;"><?= (int)$wins ?></strong><div class="muted">Siege</div></div>
                    <div><strong style="font-size:26px;"><?= (int)$quote ?> %</strong><div class="muted">Siegquote</div></div>
                    <div><strong style="font-size:26px;"><?= (int)$total ?></strong><div class="muted">Punkte gesamt</div></div>
                </div>
                <?php if ($verlauf): ?>
                    <h3 style="margin:14px 0 6px;">Letzte Runden</h3>
                    <ul style="list-style:none;padding:0;margin:0;">
                        <?php foreach (array_slice($verlauf, 0, 10) as $v): ?>
                            <li style="padding:4px 0;">
                                <?= $v['win'] ? '🏆' : '•' ?> <?= (int)$v['pts'] ?> Punkte<?= $v['win'] ? ' (Sieg)' : '' ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>

            <section class="card">
                <h2>Erfolge</h2>
                <ul style="list-style:none;padding:0;margin:0;">
                    <?php foreach ($achievements as [$label, $done]): ?>
                        <li style="padding:6px 0;<?= $done ? '' : 'opacity:.45;' ?>">
                            <?= $done ? '🏆' : '🔒' ?> <?= htmlspecialchars($label) ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>
    </div>
</div>
</body>
</html>
<!-- Version 1.6 -->