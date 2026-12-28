<?php
// Version 1.2
// Shop und Battle Pass: Coins ausgeben. Nur Kosmetik und Pass, nichts gegen Geld.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/coins_lib.php';

$u = $_SESSION['discord_user'] ?? null;
if (!$u || is_guest()) { header('Location: /index.php'); exit; }
$key = (string)$u['id'];
if (empty($_SESSION['shop_csrf'])) $_SESSION['shop_csrf'] = bin2hex(random_bytes(16));
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$meldung = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string)$_SESSION['shop_csrf'], (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Ungültige Anfrage.');
    }
    $aktion = (string)($_POST['aktion'] ?? '');
    $artikel = (string)($_POST['artikel'] ?? '');
    if ($aktion === 'kaufen') {
        if (!isset(SHOP_ARTIKEL[$artikel])) {
            $meldung = 'Unbekannter Artikel.';
        } elseif (coins_hat_artikel($key, $artikel)) {
            $meldung = 'Du hast diesen Artikel schon.';
        } elseif (coins_buchen($key, -SHOP_ARTIKEL[$artikel]['preis'], 'kauf', 'kauf:' . $artikel . ':' . $key)) {
            db()->prepare('INSERT IGNORE INTO kr_shop_kaeufe (user_key, artikel) VALUES (?, ?)')->execute([$key, $artikel]);
            $meldung = SHOP_ARTIKEL[$artikel]['name'] . ' freigeschaltet.';
        } else {
            $meldung = 'Nicht genug Coins.';
        }
    } elseif ($aktion === 'ausruesten') {
        if (isset(SHOP_ARTIKEL[$artikel]) && coins_hat_artikel($key, $artikel) && in_array(SHOP_ARTIKEL[$artikel]['typ'], ['rahmen', 'titel'], true)) {
            db()->prepare('INSERT INTO kr_ausruestung (user_key, typ, artikel) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE artikel = VALUES(artikel)')
                ->execute([$key, SHOP_ARTIKEL[$artikel]['typ'], $artikel]);
            $meldung = SHOP_ARTIKEL[$artikel]['name'] . ' ausgerüstet.';
        }
    } elseif ($aktion === 'ablegen') {
        $typ = (string)($_POST['typ'] ?? '');
        if (in_array($typ, ['rahmen', 'titel'], true)) {
            db()->prepare('DELETE FROM kr_ausruestung WHERE user_key = ? AND typ = ?')->execute([$key, $typ]);
            $meldung = 'Abgelegt.';
        }
    } elseif ($aktion === 'pass_kaufen') {
        if (pass_besitzt($key)) {
            $meldung = 'Du hast den Pass schon.';
        } elseif (coins_buchen($key, -PASS_PREIS, 'kauf', 'pass:' . PASS_SAISON . ':' . $key)) {
            db()->prepare('INSERT IGNORE INTO kr_pass_besitz (user_key, saison) VALUES (?, ?)')->execute([$key, PASS_SAISON]);
            $meldung = 'Battle Pass gekauft.';
        } else {
            $meldung = 'Nicht genug Coins.';
        }
    }
}

// Stufen-Belohnungen gutschreiben (idempotent), dann Stand anzeigen
pass_stufen_abholen($key);
$stand = coins_stand($key);
$stufe = pass_stufe($key);
$passBesitz = pass_besitzt($key);
$ausr = ausruestung($key);
$saisonStartet = time() < strtotime(PASS_START);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <title>Shop – KittysQuiz</title>
    <style>
        body { margin: 0; padding: 22px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff; background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); }
        .card { max-width: 560px; margin: 30px auto; background: rgba(255,255,255,.07); border-radius: 22px; padding: 24px; line-height: 1.6; }
        .artikel { background: rgba(255,255,255,.08); border-radius: 14px; padding: 14px; margin: 10px 0; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
        button { padding: 10px 16px; border: 0; border-radius: 999px; font-weight: 700; background: #ffd23f; color: #2a1b00; cursor: pointer; }
        button.ghost { background: #3b2a6b; color: #fff; }
        button:disabled { opacity: .4; cursor: default; }
        a { color: #9ff0ff; }
        .meldung { background: rgba(255,255,255,.12); border-radius: 12px; padding: 10px; margin: 10px 0; }
        .leiste { height: 12px; background: rgba(255,255,255,.12); border-radius: 999px; overflow: hidden; margin: 8px 0; }
        .leiste span { display: block; height: 100%; background: #ffd23f; }
        h2 { font-size: 20px; margin: 22px 0 6px; color: #ffd23f; }
    </style>
</head>
<body>
<div class="card">
    <p><a class="btn btn-ghost btn-small" href="/lobby.php">← Zur Lobby</a></p>
    <h1>Shop</h1>
    <p>Du hast <strong><?= $h($stand) ?> Coins</strong>. Coins verdienst du mit dem Tagesbonus, gewonnenen Runden und Erfolgen. Kaufen kannst du sie nicht.</p>
    <?php if ($meldung): ?><div class="meldung"><?= $h($meldung) ?></div><?php endif; ?>

    <h2>Battle Pass</h2>
    <?php if ($saisonStartet): ?>
        <p>Season 1 startet am 1. Januar 2027. Der Pass kann schon jetzt gekauft werden. Stufen und Belohnungen zählen erst ab dem Start. Coins, die du vorher verdienst, bringen dir in der Season nichts.</p>
    <?php else: ?>
        <p>Stufe <?= (int)$stufe ?> von 10 in dieser Saison. Pro 100 in der Saison verdienten Coins steigt die Stufe.</p>
    <?php endif; ?>
    <div class="leiste"><span style="width:<?= (int)($stufe * 10) ?>%"></span></div>
    <?php if ($passBesitz): ?>
        <p>✔ Du hast den Pass. Er bringt dir zusätzlich Coins und Stufen-Belohnungen.</p>
    <?php else: ?>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= $h($_SESSION['shop_csrf']) ?>">
            <input type="hidden" name="aktion" value="pass_kaufen">
            <button type="submit" <?= $stand < PASS_PREIS ? 'disabled' : '' ?>>Pass kaufen · <?= (int)PASS_PREIS ?> Coins</button>
        </form>
    <?php endif; ?>

    <h2>Profil</h2>
    <?php foreach (SHOP_ARTIKEL as $code => $a):
        $hat = coins_hat_artikel($key, $code);
        $an = isset($ausr[$a['typ']]) && $ausr[$a['typ']] === $code; ?>
        <div class="artikel">
            <div><strong><?= $h($a['name']) ?></strong><br><small><?= $h($a['beschreibung']) ?></small></div>
            <?php if (!$hat): ?>
                <form method="post">
                    <input type="hidden" name="csrf" value="<?= $h($_SESSION['shop_csrf']) ?>">
                    <input type="hidden" name="aktion" value="kaufen">
                    <input type="hidden" name="artikel" value="<?= $h($code) ?>">
                    <button type="submit" <?= $stand < $a['preis'] ? 'disabled' : '' ?>><?= (int)$a['preis'] ?> Coins</button>
                </form>
            <?php elseif ($a['typ'] === 'farbe'): ?>
                <span>✔ Besitz</span>
            <?php elseif ($an): ?>
                <form method="post">
                    <input type="hidden" name="csrf" value="<?= $h($_SESSION['shop_csrf']) ?>">
                    <input type="hidden" name="aktion" value="ablegen">
                    <input type="hidden" name="typ" value="<?= $h($a['typ']) ?>">
                    <button type="submit" class="ghost">Ablegen</button>
                </form>
            <?php else: ?>
                <form method="post">
                    <input type="hidden" name="csrf" value="<?= $h($_SESSION['shop_csrf']) ?>">
                    <input type="hidden" name="aktion" value="ausruesten">
                    <input type="hidden" name="artikel" value="<?= $h($code) ?>">
                    <button type="submit">Ausrüsten</button>
                </form>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>
</body>
</html>
