<?php
// Version 1.2
// Admin: Löschanträge stellen, Einspruchsfristen sehen, abgelaufene Konten löschen.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/loeschung/lib.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
if (!auth_is_admin()) { http_response_code(403); exit('Kein Zugriff. <a href="/team.php">Team-Funktionen</a>'); }
$me = (string)$user['id'];

if (empty($_SESSION['lo_csrf'])) { $_SESSION['lo_csrf'] = bin2hex(random_bytes(16)); }
$csrf = $_SESSION['lo_csrf'];

$msg = (string)($_SESSION['lo_msg'] ?? '');
unset($_SESSION['lo_msg']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        $_SESSION['lo_msg'] = 'Sitzung abgelaufen, bitte neu versuchen.';
    } else {
        $aktion = (string)($_POST['aktion'] ?? '');
        if ($aktion === 'antrag') {
            $key = (string)($_POST['user_key'] ?? '');
            $grund = trim((string)($_POST['grund'] ?? ''));
            if ($key === '' || $key === $me) {
                $_SESSION['lo_msg'] = 'Dieser Account kann nicht ausgewählt werden.';
            } elseif (mb_strlen($grund) < 10) {
                $_SESSION['lo_msg'] = 'Bitte einen Grund mit mindestens 10 Zeichen angeben.';
            } else {
                $st = db()->prepare('SELECT email FROM kr_emails WHERE user_key = ?');
                $st->execute([$key]);
                $email = (string)$st->fetchColumn();
                $p = db()->prepare('SELECT display_name FROM kr_profiles WHERE user_key = ?');
                $p->execute([$key]);
                $name = (string)$p->fetchColumn();
                $fehler = loeschung_antrag($key, $email, $name, $grund, $me);
                if ($fehler) {
                    $_SESSION['lo_msg'] = $fehler;
                } elseif ($email === '') {
                    $_SESSION['lo_msg'] = 'Antrag gestellt. Ohne E-Mail sieht der Nutzer den Hinweis beim Anmelden, Frist 30 Tage.';
                } else {
                    $_SESSION['lo_msg'] = 'Löschantrag gestellt, die E-Mail mit dem Einspruchs-Link ist raus.';
                }
            }
        } elseif ($aktion === 'zurueckziehen') {
            $id = (int)($_POST['id'] ?? 0);
            db()->prepare("UPDATE kr_deletion_requests SET status = 'withdrawn', closed_at = NOW() WHERE id = ? AND status = 'pending'")->execute([$id]);
            $_SESSION['lo_msg'] = 'Antrag zurückgezogen, das Konto ist wieder freigegeben.';
        } elseif ($aktion === 'loeschen') {
            $id = (int)($_POST['id'] ?? 0);
            $st = db()->prepare("SELECT user_key, ends_at FROM kr_deletion_requests WHERE id = ? AND status = 'pending'");
            $st->execute([$id]);
            $r = $st->fetch();
            if (!$r) {
                $_SESSION['lo_msg'] = 'Antrag nicht gefunden.';
            } elseif (strtotime((string)$r['ends_at']) > time()) {
                $_SESSION['lo_msg'] = 'Die Einspruchsfrist läuft noch.';
            } else {
                try {
                    loeschung_loeschen((string)$r['user_key']);
                    db()->prepare("UPDATE kr_deletion_requests SET status = 'deleted', closed_at = NOW() WHERE id = ?")->execute([$id]);
                    $_SESSION['lo_msg'] = 'Konto gelöscht.';
                } catch (Throwable $e) {
                    $_SESSION['lo_msg'] = 'Löschen fehlgeschlagen, es wurde nichts verändert.';
                }
            }
        }
    }
    header('Location: /admin/admin_loeschantraege.php?' . http_build_query(['q' => (string)($_POST['q'] ?? '')]));
    exit;
}

// Suche nach Accounts für einen neuen Antrag
$q = trim((string)($_GET['q'] ?? ''));
$rows = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $st = db()->prepare('SELECT user_key, display_name, handle FROM kr_profiles WHERE display_name LIKE ? OR handle LIKE ? ORDER BY display_name LIMIT 20');
    $st->execute([$like, $like]);
    $rows = $st->fetchAll();
}

// Laufende und abgeschlossene Anträge
$antraege = db()->query("SELECT r.*, p.display_name FROM kr_deletion_requests r
                         LEFT JOIN kr_profiles p ON p.user_key COLLATE utf8mb4_unicode_ci = r.user_key COLLATE utf8mb4_unicode_ci
                         ORDER BY (r.status = 'pending') DESC, r.id DESC LIMIT 100")->fetchAll();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Löschanträge – Admin</title>
    <link rel="stylesheet" href="/css/base.css?v=1.6">
    <link rel="stylesheet" href="/css/lobby.css?v=1.1">
</head>
<body>
<div class="page">
    <header class="topbar">
        <div class="brand">Löschanträge</div>
        <a class="btn btn-ghost btn-small" href="/admin/admin_users.php">Benutzer</a>
    </header>

    <?php if ($msg): ?><p class="muted"><?= htmlspecialchars($msg) ?></p><?php endif; ?>

    <section class="card">
        <h2>Löschantrag stellen</h2>
        <form method="get" class="join-row">
            <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Name oder @benutzername">
            <button type="submit" class="btn btn-small">Suchen</button>
        </form>
        <?php foreach ($rows as $r): ?>
            <form method="post" class="invite-form" style="margin-top:12px;">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf) ?>">
                <input type="hidden" name="aktion" value="antrag">
                <input type="hidden" name="user_key" value="<?= htmlspecialchars((string)$r['user_key']) ?>">
                <input type="hidden" name="q" value="<?= htmlspecialchars($q) ?>">
                <strong><?= htmlspecialchars($r['display_name'] ?: 'Spieler') ?></strong>
                <textarea name="grund" rows="2" minlength="10" required placeholder="Grund (wird dem Nutzer per Mail mitgeteilt)"></textarea>
                <button type="submit" class="btn btn-small">Löschantrag stellen</button>
            </form>
        <?php endforeach; ?>
    </section>

    <section class="card">
        <h2>Anträge</h2>
        <?php if (!$antraege): ?><p class="muted">Keine Anträge.</p><?php endif; ?>
        <?php foreach ($antraege as $a): ?>
            <?php
                $fristEnde = strtotime((string)$a['ends_at']);
                $frist = $a['status'] === 'pending' && $fristEnde <= time();
            ?>
            <div class="room" style="margin-bottom:10px;">
                <strong><?= htmlspecialchars($a['display_name'] ?: $a['user_key']) ?></strong>
                <span class="muted">· Status: <?= htmlspecialchars($a['status']) ?></span>
                <div class="muted" style="font-size:13px;">
                    Antrag: <?= htmlspecialchars(date('d.m.Y H:i', strtotime((string)$a['created_at']))) ?>,
                    Frist bis: <?= htmlspecialchars(date('d.m.Y H:i', $fristEnde)) ?>
                    <?php if ($a['status'] === 'objected'): ?> · Einspruch am <?= htmlspecialchars(date('d.m.Y H:i', strtotime((string)$a['objected_at']))) ?><?php endif; ?>
                </div>
                <div style="font-size:14px;">Grund: <?= htmlspecialchars((string)$a['reason']) ?></div>
                <?php if ($a['status'] === 'pending'): ?>
                    <div style="display:flex;gap:8px;margin-top:8px;flex-wrap:wrap;">
                        <form method="post">
                            <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf) ?>">
                            <input type="hidden" name="aktion" value="zurueckziehen">
                            <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                            <button type="submit" class="btn btn-ghost btn-small">Zurückziehen</button>
                        </form>
                        <?php if ($frist): ?>
                        <form method="post" onsubmit="return confirm('Konto jetzt endgültig löschen?');">
                            <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf) ?>">
                            <input type="hidden" name="aktion" value="loeschen">
                            <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                            <button type="submit" class="btn btn-small">Jetzt löschen</button>
                        </form>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </section>
</div>
</body>
</html>
<!-- Version 1.2 -->