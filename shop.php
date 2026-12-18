<?php
// Version 1.0
// Shop: Coins ausgeben. Nur Kosmetik und frühe Zugänge, nichts gegen Geld.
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
    $artikel = (string)($_POST['artikel'] ?? '');
    if (!isset(SHOP_ARTIKEL[$artikel])) {
        $meldung = 'Unbekannter Artikel.';
    } elseif (coins_hat_artikel($key, $artikel)) {
        $meldung = 'Du hast diesen Artikel schon.';
    } else {
        $preis = SHOP_ARTIKEL[$artikel]['preis'];
        // Abbuchung und Kauf gehören zusammen: erst die Abbuchung, dann der Besitz
        if (coins_buchen($key, -$preis, 'kauf', 'kauf:' . $artikel . ':' . $key)) {
            db()->prepare('INSERT IGNORE INTO kr_shop_kaeufe (user_key, artikel) VALUES (?, ?)')->execute([$key, $artikel]);
            $meldung = SHOP_ARTIKEL[$artikel]['name'] . ' freigeschaltet.';
        } else {
            $meldung = 'Nicht genug Coins.';
        }
    }
}
$stand = coins_stand($key);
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
        .artikel { background: rgba(255,255,255,.08); border-radius: 14px; padding: 14px; margin: 10px 0; display: flex; justify-content: space-between; align-items: center; gap: 12px; }
        button { padding: 10px 16px; border: 0; border-radius: 999px; font-weight: 700; background: #ffd23f; color: #2a1b00; cursor: pointer; }
        button:disabled { opacity: .4; cursor: default; }
        a { color: #9ff0ff; }
        .meldung { background: rgba(255,255,255,.12); border-radius: 12px; padding: 10px; margin: 10px 0; }
    </style>
</head>
<body>
<div class="card">
    <p><a href="/lobby.php">← Zur Lobby</a></p>
    <h1>Shop</h1>
    <p>Du hast <strong><?= $h($stand) ?> Coins</strong>. Coins verdienst du mit dem Tagesbonus, gewonnenen Runden und Erfolgen. Kaufen kannst du sie nicht.</p>
    <?php if ($meldung): ?><div class="meldung"><?= $h($meldung) ?></div><?php endif; ?>
    <?php foreach (SHOP_ARTIKEL as $code => $a):
        $hat = coins_hat_artikel($key, $code); ?>
        <div class="artikel">
            <div><strong><?= $h($a['name']) ?></strong><br><small><?= $h($a['beschreibung']) ?></small></div>
            <?php if ($hat): ?>
                <span>✔ Besitz</span>
            <?php else: ?>
                <form method="post">
                    <input type="hidden" name="csrf" value="<?= $h($_SESSION['shop_csrf']) ?>">
                    <input type="hidden" name="artikel" value="<?= $h($code) ?>">
                    <button type="submit" <?= $stand < $a['preis'] ? 'disabled' : '' ?>><?= (int)$a['preis'] ?> Coins</button>
                </form>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
    <p><small>Weitere Artikel wie Rahmen, Titel und frühe Modi-Zugänge folgen.</small></p>
</div>
</body>
</html>
