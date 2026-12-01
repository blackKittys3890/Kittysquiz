<?php
// Version 1.33
// Profil: Konto-Übersicht, E-Mail ändern (mit Bestätigung), Passwort ändern (nur lokal), Konto löschen.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/invite/mail_helper.php';
require_once dirname(__DIR__) . '/referral_lib.php';
require_once dirname(__DIR__) . '/achievements_lib.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }

$key = (string)$user['id'];
$isLocal = str_starts_with($key, 'local_');
$provider = $isLocal ? 'Lokales Konto' : (str_starts_with($key, 'google_') ? 'Google' : (str_starts_with($key, 'vector_') ? 'Vector' : 'Discord'));
$msg = '';
$err = '';

// Verlauf aller Profilbilder: jedes je genutzte Bild wird gemerkt
function avatar_history_add(string $key, ?string $value): void
{
    if (!$value) return;
    db()->prepare('INSERT IGNORE INTO kr_avatar_history (user_key, avatar_hash, avatar) VALUES (?, ?, ?)')
        ->execute([$key, sha1($value), $value]);
}

// Alte Bilder nachtragen: aktuelles Profilbild, lokales Bild, Bilder der verbundenen Anmeldungen
function avatar_history_sync(string $key, array $links): void
{
    $cur = db()->prepare('SELECT avatar FROM kr_profiles WHERE user_key = ?');
    $cur->execute([$key]);
    avatar_history_add($key, $cur->fetchColumn() ?: null);

    $loc = db()->prepare('SELECT avatar FROM kr_users WHERE id = ?');
    if (str_starts_with($key, 'local_')) {
        $loc->execute([(int)substr($key, 6)]);
        $f = $loc->fetchColumn();
        if ($f) avatar_history_add($key, str_starts_with($f, '/') || str_starts_with($f, 'http') ? $f : '/uploads/' . $f);
    }
    foreach ($links as $lk) {
        $p = db()->prepare('SELECT url FROM kr_provider_avatars WHERE login_key = ?');
        $p->execute([$lk]);
        avatar_history_add($key, $p->fetchColumn() ?: null);
    }
}

// Profil-Zeile holen, für Discord/Google beim ersten Aufruf anlegen
function ensure_profile(string $key, string $name, bool $isLocal): array
{
    $st = db()->prepare('SELECT display_name, handle, badge, profil_farbe, profil_farbe2 FROM kr_profiles WHERE user_key = ?');
    $st->execute([$key]);
    if ($r = $st->fetch()) return $r;

    if ($isLocal) {
        $u = db()->prepare('SELECT username FROM kr_users WHERE id = ?');
        $u->execute([(int)substr($key, 6)]);
        $handle = (string)$u->fetchColumn();
    } else {
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) ?: '';
        $base = substr(strtolower(preg_replace('/[^a-z0-9_.]/i', '', $ascii)), 0, 14) ?: 'spieler';
        $handle = $base;
        for ($i = 0; $i < 50; $i++) {
            $c = db()->prepare('SELECT 1 FROM kr_profiles WHERE handle = ?');
            $c->execute([$handle]);
            if (!$c->fetchColumn()) break;
            $handle = $base . random_int(10, 99999);
        }
    }
    db()->prepare('INSERT INTO kr_profiles (user_key, display_name, handle) VALUES (?, ?, ?)')
        ->execute([$key, $name, $handle]);
    return ['display_name' => $name, 'handle' => $handle];
}

$links = linked_logins($key);
// Discord-Bild für bestehende Discord-Konten nachtragen (falls noch nicht gespeichert)
if (!$isLocal && !str_starts_with($key, 'google_')) {
    $cur = $user['avatar'] ?? '';
    $ownUrl = ($cur && !str_starts_with($cur, '/') && !str_starts_with($cur, 'http'))
        ? 'https://cdn.discordapp.com/avatars/' . $key . '/' . $cur . '.png'
        : 'https://cdn.discordapp.com/embed/avatars/' . (((int)$key >> 22) % 6) . '.png';
    db()->prepare('INSERT IGNORE INTO kr_provider_avatars (login_key, url) VALUES (?, ?)')->execute([$key, $ownUrl]);
}
avatar_history_sync($key, $links);
if (!empty($_SESSION['profile_msg'])) { $msg = $_SESSION['profile_msg']; unset($_SESSION['profile_msg']); }
$profile = ensure_profile($key, (string)($user['name'] ?? $user['username'] ?? 'Spieler'), $isLocal);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'change_password') {
        if (!$isLocal) {
            $err = 'Das Passwort gehört zu deinem Discord- bzw. Google-Konto und wird dort geändert.';
        } else {
            $current = $_POST['current'] ?? '';
            $new = $_POST['new'] ?? '';
            $new2 = $_POST['new2'] ?? '';
            $id = (int)substr($key, 6);
            $st = db()->prepare('SELECT password_hash FROM kr_users WHERE id = ?');
            $st->execute([$id]);
            $hash = $st->fetchColumn();
            if (!$hash || !password_verify($current, $hash)) $err = 'Das aktuelle Passwort stimmt nicht.';
            elseif (mb_strlen($new) < 8) $err = 'Das neue Passwort braucht mindestens 8 Zeichen.';
            elseif ($new !== $new2) $err = 'Die beiden neuen Passwörter stimmen nicht überein.';
            else {
                db()->prepare('UPDATE kr_users SET password_hash = ? WHERE id = ?')
                    ->execute([password_hash($new, PASSWORD_DEFAULT), $id]);
                $msg = 'Passwort wurde geändert.';
            }
        }
    }

    elseif ($action === 'change_names') {
        $display = trim($_POST['display_name'] ?? '');
        $handle = strtolower(trim($_POST['handle'] ?? ''));
        if (mb_strlen($display) < 1 || mb_strlen($display) > 32) {
            $err = 'Der Anzeigename braucht 1 bis 32 Zeichen.';
        } elseif (!preg_match('/^[a-z0-9_.]{3,20}$/', $handle)) {
            $err = 'Der Benutzername braucht 3 bis 20 Zeichen: Buchstaben (a–z), Zahlen, Punkt oder Unterstrich.';
        } else {
            $c = db()->prepare('SELECT 1 FROM kr_profiles WHERE handle = ? AND user_key <> ?');
            $c->execute([$handle, $key]);
            $taken = (bool)$c->fetchColumn();
            if ($isLocal) {
                $c2 = db()->prepare('SELECT 1 FROM kr_users WHERE username = ? AND id <> ?');
                $c2->execute([$handle, (int)substr($key, 6)]);
                $taken = $taken || (bool)$c2->fetchColumn();
            }
            if ($taken) {
                $err = 'Dieser Benutzername ist schon vergeben.';
            } else {
                $p = db();
                $p->prepare('UPDATE kr_profiles SET display_name = ?, handle = ? WHERE user_key = ?')->execute([$display, $handle, $key]);
                if ($isLocal) {
                    $p->prepare('UPDATE kr_users SET username = ? WHERE id = ?')->execute([$handle, (int)substr($key, 6)]);
                }
                // Anzeige überall aktualisieren: Sitzung, laufende Räume, Merk-Einträge
                $_SESSION['discord_user']['name'] = $display;
                $_SESSION['discord_user']['username'] = $handle;
                $p->prepare('UPDATE kr_room_players SET username = ? WHERE discord_id = ?')->execute([$display, $key]);
                $rows = $p->prepare('SELECT id, payload FROM kr_remember WHERE user_key = ?');
                $rows->execute([$key]);
                foreach ($rows->fetchAll() as $r) {
                    $data = json_decode($r['payload'], true) ?: [];
                    $data['name'] = $display;
                    $data['username'] = $handle;
                    $p->prepare('UPDATE kr_remember SET payload = ? WHERE id = ?')
                        ->execute([json_encode($data, JSON_UNESCAPED_UNICODE), $r['id']]);
                }
                $profile = ['display_name' => $display, 'handle' => $handle];
                $msg = 'Name und Benutzername wurden gespeichert.';
            }
        }
    }

    elseif ($action === 'set_avatar') {
        $choice = $_POST['avatar_choice'] ?? '';
        $value = null;
        if (preg_match('/^def:([0-5])$/', $choice, $dm)) {
            $value = 'https://cdn.discordapp.com/embed/avatars/' . (int)$dm[1] . '.png';
        } elseif (str_starts_with($choice, 'hist:')) {
            $h = db()->prepare('SELECT avatar FROM kr_avatar_history WHERE id = ? AND user_key = ?');
            $h->execute([(int)substr($choice, 5), $key]);
            $value = $h->fetchColumn() ?: null;
        } elseif (str_starts_with($choice, 'preset:') && in_array('/img/avatars/' . basename(substr($choice, 7)), avatar_presets(), true)) {
            $value = '/img/avatars/' . basename(substr($choice, 7));
        } elseif ($choice === 'upload' && !empty($_FILES['avatar_file']['name'])) {
            $f = $_FILES['avatar_file'];
            $info = $f['error'] === UPLOAD_ERR_OK ? @getimagesize($f['tmp_name']) : false;
            $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp'][$info['mime'] ?? ''] ?? null;
            if (!$info || !$ext || $f['size'] > 2 * 1024 * 1024) {
                $err = 'Profilbild: nur PNG, JPG, GIF oder WebP bis 2 MB.';
            } else {
                $dir = dirname(__DIR__) . '/uploads/avatars';
                if (!is_dir($dir)) mkdir($dir, 0755, true);
                $name = bin2hex(random_bytes(12)) . '.' . $ext;
                if (move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) {
                    $value = '/uploads/avatars/' . $name;
                } else {
                    $err = 'Das Bild konnte nicht gespeichert werden.';
                }
            }
        } else {
            $err = 'Bitte wähle ein Profilbild aus.';
        }

        if ($value !== null && !$err) {
            db()->prepare('UPDATE kr_profiles SET avatar = ? WHERE user_key = ?')->execute([$value, $key]);
            avatar_history_add($key, $value);
            $_SESSION['discord_user']['avatar'] = $value;
            $user = $_SESSION['discord_user'];
            $p = db();
            $p->prepare('UPDATE kr_room_players SET avatar = ? WHERE discord_id = ?')->execute([$value, $key]);
            $rows = $p->prepare('SELECT id, payload FROM kr_remember WHERE user_key = ?');
            $rows->execute([$key]);
            foreach ($rows->fetchAll() as $r) {
                $data = json_decode($r['payload'], true) ?: [];
                $data['avatar'] = $value;
                $p->prepare('UPDATE kr_remember SET payload = ? WHERE id = ?')
                    ->execute([json_encode($data, JSON_UNESCAPED_UNICODE), $r['id']]);
            }
            $msg = 'Profilbild wurde gespeichert.';
        }
    }

    elseif ($action === 'set_badge') {
        $picked = array_values(array_unique((array)($_POST['badge'] ?? [])));
        $available = [];
        if ($isLocal) $available[] = 'local';
        foreach ($links as $lk) {
            if (str_starts_with($lk, 'google_')) $available[] = 'google';
            elseif (str_starts_with($lk, 'vector_')) $available[] = 'vector';
            elseif (!str_starts_with($lk, 'local_')) $available[] = 'discord';
        }
        $available = array_values(array_unique($available));
        $valid = array_values(array_intersect($picked, $available));
        if (count($valid) !== count($picked)) {
            $err = 'Ein gewähltes Badge ist für dein Profil nicht verfügbar.';
        } else {
            $store = $valid ? implode(',', $valid) : null;
            db()->prepare('UPDATE kr_profiles SET badge = ? WHERE user_key = ?')->execute([$store, $key]);
            $profile['badge'] = $store;
            $msg = 'Badges wurden gespeichert.';
        }
    }

    elseif ($action === 'set_farbe') {
        // Profilfarbe für den Verlauf: nur gültige Hex-Werte. Die zweite Farbe ist Premium vorbehalten.
        $farbe = strtolower(trim((string)($_POST['profil_farbe'] ?? '')));
        $farbe2 = strtolower(trim((string)($_POST['profil_farbe2'] ?? '')));
        if (!preg_match('/^#[0-9a-f]{6}$/', $farbe)) {
            $err = 'Bitte eine gültige Farbe wählen.';
        } else {
            $zweite = null;
            if (preg_match('/^#[0-9a-f]{6}$/', $farbe2) && farben_perk($key)) $zweite = $farbe2;
            db()->prepare('UPDATE kr_profiles SET profil_farbe = ?, profil_farbe2 = ? WHERE user_key = ?')->execute([$farbe, $zweite, $key]);
            $profile['profil_farbe'] = $farbe;
            $profile['profil_farbe2'] = $zweite;
            $msg = 'Profilfarbe wurde gespeichert.';
        }
    }

    elseif ($action === 'reset_farbe') {
        // Auf den Standard zurücksetzen (beide Farben leer)
        db()->prepare('UPDATE kr_profiles SET profil_farbe = NULL, profil_farbe2 = NULL WHERE user_key = ?')->execute([$key]);
        $profile['profil_farbe'] = null;
        $profile['profil_farbe2'] = null;
        $msg = 'Profilfarben wurden zurückgesetzt.';
    }

    elseif ($action === 'set_kosmetik') {
        // Nur freigeschaltete Auswahl. '' = keiner.
        $opt = kosmetik_optionen($key);
        $pruef = function (string $wert, array $liste): ?string {
            if ($wert === '') return '';
            return isset($liste[$wert]) ? $wert : null;
        };
        $r = $pruef((string)($_POST['rahmen'] ?? ''), $opt['rahmen']);
        $b = $pruef((string)($_POST['hintergrund'] ?? ''), $opt['hintergrund']);
        $f = $pruef((string)($_POST['farbe'] ?? ''), $opt['farbe']);
        if ($r === null || $b === null || $f === null) {
            $err = 'Diese Auswahl ist nicht freigeschaltet.';
        } else {
            db()->prepare('INSERT INTO kr_profil_auswahl (user_key, rahmen, hintergrund, farbe) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE rahmen = VALUES(rahmen), hintergrund = VALUES(hintergrund), farbe = VALUES(farbe)')->execute([$key, $r, $b, $f]);
            $msg = 'Kosmetik wurde gespeichert.';
        }
    }

    elseif ($action === 'unlink') {
        $login = $_POST['login_key'] ?? '';
        if (!in_array($login, linked_logins($key), true) || $login === $key) {
            $err = 'Dieses Konto kann hier nicht getrennt werden.';
        } else {
            db()->prepare('DELETE FROM kr_links WHERE login_key = ? AND profile_key = ?')->execute([$login, $key]);
            $msg = 'Konto getrennt. Es ist jetzt wieder ein eigenes Konto.';
        }
    }

    elseif ($action === 'change_email') {
        $new = strtolower(trim($_POST['email'] ?? ''));
        if (!filter_var($new, FILTER_VALIDATE_EMAIL) || mb_strlen($new) > 190) {
            $err = 'Bitte eine gültige E-Mail-Adresse eingeben.';
        } else {
            $st = db()->prepare('SELECT 1 FROM kr_emails WHERE email = ? AND user_key <> ?');
            $st->execute([$new, $key]);
            if ($st->fetchColumn()) {
                $err = 'Diese E-Mail-Adresse wird schon verwendet.';
            } else {
                $raw = bin2hex(random_bytes(32));
                db()->prepare('INSERT INTO kr_tokens (type, user_key, token_hash, payload, expires_at) VALUES (?, ?, ?, ?, NOW() + INTERVAL 1 DAY)')
                    ->execute(['email', $key, hash('sha256', $raw), json_encode(['email' => $new])]);
                $url = 'https://kittysquiz.app/profile/confirm_email.php?token=' . $raw;
                $text = "Hallo,\n\nbitte bestätige die neue E-Mail-Adresse für dein KittysRätsel-Konto:\n\n$url\n\n"
                      . "Der Link ist 24 Stunden gültig. Wenn du das nicht warst, ignoriere diese Mail.\n\nKittysRätsel\nhttps://kittysquiz.app\n";
                if (send_app_mail($new, 'Bitte neue E-Mail bestätigen', $text)) {
                    $msg = 'Wir haben einen Bestätigungslink an die neue Adresse geschickt. Die Adresse wird erst nach dem Klick geändert.';
                } else {
                    $err = 'Die Bestätigungsmail konnte nicht verschickt werden. Bitte später erneut versuchen.';
                }
            }
        }
    }

    elseif ($action === 'delete_account') {
        if (trim($_POST['confirm'] ?? '') !== 'LÖSCHEN') {
            $err = 'Bitte gib zur Bestätigung genau LÖSCHEN ein.';
        } else {
            $p = db();
            $p->prepare('DELETE FROM kr_room_players WHERE discord_id = ?')->execute([$key]);
            $p->prepare('DELETE FROM kr_rooms WHERE host_id = ?')->execute([$key]);
            $p->prepare('DELETE FROM kr_remember WHERE user_key = ?')->execute([$key]);
            $p->prepare('DELETE FROM kr_emails WHERE user_key = ?')->execute([$key]);
            $p->prepare('DELETE FROM kr_admins WHERE user_key = ?')->execute([$key]);
            $p->prepare('DELETE FROM kr_tokens WHERE user_key = ?')->execute([$key]);
            if ($isLocal) {
                $p->prepare('DELETE FROM kr_users WHERE id = ?')->execute([(int)substr($key, 6)]);
            }
            remember_clear();
            $_SESSION = [];
            session_destroy();
            header('Location: /index.php');
            exit;
        }
    }
}

$email = auth_email_for($key);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mein Profil – <?= htmlspecialchars(defined('APP_NAME') ? APP_NAME : 'KittysRätsel') ?></title>
    <link rel="stylesheet" href="/css/base.css?v=1.4">
    <link rel="stylesheet" href="/css/lobby.css?v=1.1">
</head>
<body>
<div class="page">
    <header class="topbar">
        <div class="brand">Mein Profil</div>
        <a class="btn btn-ghost btn-small" href="/lobby.php">Zur Lobby</a>
    </header>

    <?php if ($msg): ?><div class="card msg" style="margin-bottom:18px;"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="card error" style="margin-bottom:18px;"><?= htmlspecialchars($err) ?></div><?php endif; ?>

    <div class="stack">
        <section class="card">
            <h2>Konto</h2>
            <p><strong>Anzeigename:</strong> <?= htmlspecialchars($profile['display_name']) ?></p>
            <p><strong>Benutzername:</strong> @<?= htmlspecialchars($profile['handle']) ?></p>
            <p><strong>Anmeldung:</strong> <?= htmlspecialchars($provider) ?></p>
            <p><strong>E-Mail:</strong> <?= htmlspecialchars($email ?? 'nicht hinterlegt') ?></p>
            <p class="muted">Name und Profilbild bei Discord und Google kommen vom Anbieter.</p>
        </section>

        <section class="card">
            <h2>Profilfarbe</h2>
            <?php $farbe = preg_match('/^#[0-9a-f]{6}$/', (string)($profile['profil_farbe'] ?? '')) ? $profile['profil_farbe'] : '#7c3aed'; ?>
            <p class="muted">Die Farbe bildet mit einer zweiten Farbe einen Verlauf auf deinem Profil.</p>
            <?php
            // Die zweite Farbe gilt nur mit Recht (Premium, Admin, Developer, VIP). Ohne Recht zeigt die Seite den Standard.
            $istPremium = farben_perk($key);
            $farbe2 = ($istPremium && preg_match('/^#[0-9a-f]{6}$/', (string)($profile['profil_farbe2'] ?? ''))) ? $profile['profil_farbe2'] : '#14233b';
            ?>
            <div style="height:48px;border-radius:12px;background:linear-gradient(90deg,<?= htmlspecialchars($farbe) ?>,<?= htmlspecialchars($farbe2) ?>);margin-bottom:10px"></div>
            <form method="post" class="invite-form">
                <input type="hidden" name="action" value="set_farbe">
                <label>Farbe 1 <input type="color" name="profil_farbe" value="<?= htmlspecialchars($farbe) ?>"></label>
                <?php if ($istPremium): ?>
                    <label>Farbe 2 (Premium) <input type="color" name="profil_farbe2" value="<?= htmlspecialchars($farbe2) ?>"></label>
                <?php else: ?>
                    <p class="muted">Die zweite Farbe ist für Premium-Mitglieder. Freunde einladen bringt Premium-Tage.</p>
                <?php endif; ?>
                <button type="submit" class="btn">Farbe speichern</button>
            </form>
            <form method="post" class="invite-form" style="margin-top:8px">
                <input type="hidden" name="action" value="reset_farbe">
                <button type="submit" class="btn">Auf Standard zurücksetzen</button>
            </form>
        </section>

        <section class="card">
            <h2>Kosmetik</h2>
            <?php
            $kOpt = kosmetik_optionen($key);
            $kAkt = kosmetik_aktiv($key);
            $kleer = !$kOpt['rahmen'] && !$kOpt['hintergrund'] && !$kOpt['farbe'];
            ?>
            <p class="muted">Rahmen, Lobby-Hintergrund und Namensfarbe aus dem Adventskalender.</p>
            <?php if ($kleer): ?>
                <p class="muted">Noch nichts freigeschaltet. Öffne Türchen im Adventskalender.</p>
            <?php else: ?>
            <style>
                .kos-vorschau-bg { position: relative; display: flex; align-items: center; gap: 14px; min-height: 110px; padding: 18px; border-radius: 16px; border: 1px solid rgba(255,255,255,.1); background: linear-gradient(180deg, #14233b, #0b1626); transition: background .3s; }
                .kos-bubble { flex: 0 0 auto; width: 64px; height: 64px; border-radius: 50%; overflow: hidden; border: 2px solid rgba(255,255,255,.2); transition: box-shadow .3s; }
                .kos-bubble img { width: 100%; height: 100%; object-fit: cover; display: block; }
                .kos-name { font-size: 20px; font-weight: 800; color: #fff; transition: color .3s; word-break: break-word; }
            </style>
            <div class="kos-vorschau-bg" id="kosBg" aria-label="Vorschau">
                <span class="kos-bubble" id="kosBubble"><img src="<?= htmlspecialchars(kr_avatar($key, $user['avatar'] ?? null)) ?>" alt=""></span>
                <span class="kos-name" id="kosName"><?= htmlspecialchars($user['name'] ?? $user['username'] ?? '') ?><?= in_array('krone', user_designs($key), true) ? ' 👑' : '' ?></span>
            </div>
            <p class="muted">Vorschau: so sieht es aus, bevor du speicherst. Die Animationen der Hintergründe laufen nur in der Lobby.</p>
            <form method="post" class="invite-form" id="kosForm">
                <input type="hidden" name="action" value="set_kosmetik">
                <label>Rahmen
                    <select name="rahmen">
                        <option value="" <?= $kAkt['rahmen'] === null ? 'selected' : '' ?>>Keiner</option>
                        <?php foreach ($kOpt['rahmen'] as $code => $label): ?>
                            <option value="<?= htmlspecialchars($code) ?>" <?= ($kAkt['rahmen'] ?? '') === $code ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Lobby-Hintergrund
                    <select name="hintergrund">
                        <option value="" <?= $kAkt['hintergrund'] === null ? 'selected' : '' ?>>Keiner</option>
                        <?php foreach ($kOpt['hintergrund'] as $code => $label): ?>
                            <option value="<?= htmlspecialchars($code) ?>" <?= ($kAkt['hintergrund'] ?? '') === $code ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Namensfarbe
                    <select name="farbe">
                        <option value="" <?= $kAkt['farbe'] === null ? 'selected' : '' ?>>Keine</option>
                        <?php foreach ($kOpt['farbe'] as $code => $label): ?>
                            <option value="<?= htmlspecialchars($code) ?>" <?= ($kAkt['farbe'] ?? '') === $code ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="submit" class="btn">Speichern</button>
            </form>
            <?php endif; ?>
        </section>

        <section class="card">
            <h2>Badge</h2>
            <p class="muted">Wähle alle Badges, die bei deinem Profil stehen sollen. Angezeigt werden sie später.</p>
            <?php
            $badgeOptions = [];
            if ($isLocal) $badgeOptions['local'] = 'Lokales Konto';
            $hasG = false; $hasD = false; $hasV = false;
            foreach ($links as $lk) {
                if (str_starts_with($lk, 'google_')) $hasG = true;
                elseif (str_starts_with($lk, 'vector_')) $hasV = true;
                elseif (!str_starts_with($lk, 'local_')) $hasD = true;
            }
            if ($hasD) $badgeOptions['discord'] = 'Discord';
            if ($hasG) $badgeOptions['google'] = 'Google';
            if ($hasV) $badgeOptions['vector'] = 'Vector';
            ?>
            <form method="post" class="invite-form">
                <input type="hidden" name="action" value="set_badge">
                <?php $currentBadges = array_filter(explode(',', (string)($profile['badge'] ?? ''))); ?>
                <?php foreach ($badgeOptions as $bv => $bl): ?>
                    <label class="remember">
                        <input type="checkbox" name="badge[]" value="<?= htmlspecialchars($bv) ?>" <?= in_array($bv, $currentBadges, true) ? 'checked' : '' ?>>
                        <?= htmlspecialchars($bl) ?>
                    </label>
                <?php endforeach; ?>
                <button type="submit" class="btn btn-block">Badge speichern</button>
            </form>
        </section>

        <section class="card">
            <h2>Freunde einladen</h2>
            <?php
            $refKey = (string)($user['id'] ?? '');
            $refCode = referral_code_for($refKey);
            $refUrl = 'https://kittysquiz.app/index.php?ref=' . $refCode;
            ?>
            <p class="muted">Lade Freunde ein. Sobald jemand über deinen Link angemeldet ist und mindestens <?= REFERRAL_MIN_QUIZ ?> verschiedene Quiz gespielt hat, bekommst du <?= REFERRAL_TAGE ?> Tage Premium.</p>
            <p><input type="text" readonly value="<?= htmlspecialchars($refUrl, ENT_QUOTES, 'UTF-8') ?>" style="width:100%" onclick="this.select()"></p>
            <p class="muted"><?= premium_active($refKey) ? 'Premium ist gerade aktiv.' : 'Kein Premium aktiv.' ?></p>
        </section>

        <section class="card">
            <h2>API-Schlüssel</h2>
            <p class="muted">Eigene Schlüssel für KI-Anbieter (Groq, Gemini, Claude, ChatGPT, DeepSeek) verschlüsselt hinterlegen.</p>
            <a class="btn btn-small" href="/profile/api_keys.php">API-Schlüssel verwalten</a>
        </section>

        <section class="card">
            <h2>Verbundene Konten</h2>
            <p class="muted">Mehrere Anmeldungen teilen sich ein Profil. Mit jedem verbundenen Konto kannst du dich anmelden und dasselbe Profil nutzen.</p>
            <?php foreach (linked_logins($key) as $lk):
                $lp = str_starts_with($lk, 'google_') ? 'Google' : (str_starts_with($lk, 'local_') ? 'Lokales Konto' : (str_starts_with($lk, 'vector_') ? 'Vector' : 'Discord'));
            ?>
                <div class="room" style="margin-bottom:8px;">
                    <div><strong><?= htmlspecialchars($lp) ?></strong><?= $lk === $key ? ' <span class="muted">(Hauptkonto)</span>' : '' ?></div>
                    <?php if (!str_starts_with($lk, 'local_')): ?>
                        <a class="btn btn-ghost btn-small" href="/profile/link.php?provider=<?= str_starts_with($lk, 'google_') ? 'google' : (str_starts_with($lk, 'vector_') ? 'vector' : 'discord') ?>">Bild aktualisieren</a>
                    <?php endif; ?>
                    <?php if ($lk !== $key): ?>
                        <form method="post" class="inline" onsubmit="return confirm('Dieses Konto wirklich trennen?');">
                            <input type="hidden" name="action" value="unlink">
                            <input type="hidden" name="login_key" value="<?= htmlspecialchars($lk) ?>">
                            <button class="btn btn-ghost btn-small" type="submit">Trennen</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            <div class="links" style="margin-top:10px;">
                <?php
                $hasDiscord = false; $hasGoogle = false; $hasVector = false;
                foreach ($links as $lk) {
                    if (str_starts_with($lk, 'google_')) $hasGoogle = true;
                    elseif (str_starts_with($lk, 'vector_')) $hasVector = true;
                    elseif (!str_starts_with($lk, 'local_')) $hasDiscord = true;
                }
                ?>
                <?php if (!$hasDiscord): ?><a class="btn btn-small" href="/profile/link.php?provider=discord">Discord verbinden</a><?php endif; ?>
                <?php if (!$hasGoogle): ?><a class="btn btn-small" href="/profile/link.php?provider=google">Google verbinden</a><?php endif; ?>
                <?php if (!$hasVector): ?><a class="btn btn-small" href="/profile/link.php?provider=vector">Vector verbinden</a><?php endif; ?>
            </div>
        </section>

        <section class="card">
            <h2>Anzeigename &amp; Benutzername</h2>
            <p class="muted">Der Anzeigename ist frei wählbar und darf doppelt vorkommen. Der Benutzername ist einmalig und dient zur Identifikation.<?= $isLocal ? ' Mit dem Benutzernamen meldest du dich auch an.' : '' ?></p>
            <form method="post" class="invite-form">
                <input type="hidden" name="action" value="change_names">
                <input type="text" name="display_name" required maxlength="32" value="<?= htmlspecialchars($profile['display_name']) ?>" placeholder="Anzeigename">
                <input type="text" name="handle" required minlength="3" maxlength="20" pattern="[a-zA-Z0-9_.]{3,20}" value="<?= htmlspecialchars($profile['handle']) ?>" placeholder="Benutzername">
                <button type="submit" class="btn btn-block">Speichern</button>
            </form>
        </section>

        <section class="card">
            <h2>Profilbild</h2>
            <p><img src="<?= htmlspecialchars(kr_avatar($key, $user['avatar'] ?? null)) ?>" alt="" style="width:96px;height:96px;border-radius:50%;object-fit:cover;border:3px solid var(--mint);"></p>
            <form method="post" enctype="multipart/form-data" class="invite-form">
                <input type="hidden" name="action" value="set_avatar">

                <?php
                $hist = db()->prepare('SELECT id, avatar FROM kr_avatar_history WHERE user_key = ? ORDER BY created_at DESC, id DESC');
                $hist->execute([$key]);
                $history = $hist->fetchAll();
                ?>
                <?php if ($history): ?>
                    <p class="muted" style="margin:8px 0 4px;">Deine bisherigen Bilder:</p>
                    <div style="display:flex;gap:10px;flex-wrap:wrap;">
                        <?php foreach ($history as $h): ?>
                            <label style="cursor:pointer;">
                                <input type="radio" name="avatar_choice" value="hist:<?= (int)$h['id'] ?>" style="display:none;">
                                <img src="<?= htmlspecialchars($h['avatar']) ?>" alt="" style="width:56px;height:56px;border-radius:50%;object-fit:cover;border:2px solid transparent;">
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <p class="muted" style="margin:8px 0 4px;">Standardbilder:</p>
                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    <?php foreach (linked_logins($key) as $lk):
                        $lu = linked_avatar_url($key, $lk);
                        if (!$lu) continue;
                        $lp = str_starts_with($lk, 'google_') ? 'Google' : (str_starts_with($lk, 'local_') ? 'Lokal' : 'Discord');
                    ?>
                        <label style="cursor:pointer;" title="Mein <?= htmlspecialchars($lp) ?>-Bild">
                            <input type="radio" name="avatar_choice" value="provider:<?= htmlspecialchars($lk) ?>" style="display:none;">
                            <img src="<?= htmlspecialchars($lu) ?>" alt="Mein <?= htmlspecialchars($lp) ?>-Bild" style="width:56px;height:56px;border-radius:50%;object-fit:cover;border:2px solid transparent;">
                        </label>
                    <?php endforeach; ?>
                    <?php foreach (avatar_presets() as $n => $pathPreset): ?>
                        <label style="cursor:pointer;">
                            <input type="radio" name="avatar_choice" value="preset:<?= htmlspecialchars(basename($pathPreset)) ?>" style="display:none;">
                            <img src="<?= htmlspecialchars($pathPreset) ?>" alt="Standardbild <?= $n + 1 ?>" style="width:56px;height:56px;border-radius:50%;border:2px solid transparent;">
                        </label>
                    <?php endforeach; ?>
                </div>

                <p class="muted" style="margin:8px 0 4px;">Oder eigenes Bild:</p>
                <label class="remember"><input type="radio" name="avatar_choice" value="upload"> Eigenes Bild hochladen</label>
                <input type="file" name="avatar_file" accept="image/png,image/jpeg,image/gif,image/webp">

                <button type="submit" class="btn btn-block">Profilbild speichern</button>
            </form>
        </section>

        <section class="card">
            <h2>E-Mail ändern</h2>
            <p class="muted">Du bekommst einen Bestätigungslink an die neue Adresse. Erst nach dem Klick wird sie geändert.</p>
            <form method="post" class="invite-form">
                <input type="hidden" name="action" value="change_email">
                <input type="email" name="email" required maxlength="190" placeholder="Neue E-Mail-Adresse">
                <button type="submit" class="btn btn-block">Bestätigungslink schicken</button>
            </form>
        </section>

        <?php if ($isLocal): ?>
        <section class="card">
            <h2>Passwort ändern</h2>
            <form method="post" class="invite-form">
                <input type="hidden" name="action" value="change_password">
                <input type="password" name="current" required placeholder="Aktuelles Passwort" autocomplete="current-password">
                <input type="password" name="new" required minlength="8" placeholder="Neues Passwort (mind. 8 Zeichen)" autocomplete="new-password">
                <input type="password" name="new2" required minlength="8" placeholder="Neues Passwort wiederholen" autocomplete="new-password">
                <button type="submit" class="btn btn-block">Passwort ändern</button>
            </form>
        </section>
        <?php endif; ?>

        <section class="card">
            <h2>Konto löschen</h2>
            <p class="muted">Dabei werden dein Konto, deine E-Mail, deine Räume und deine Teilnahmen dauerhaft entfernt. Das lässt sich nicht rückgängig machen.</p>
            <form method="post" class="invite-form" onsubmit="return confirm('Konto wirklich löschen?');">
                <input type="hidden" name="action" value="delete_account">
                <input type="text" name="confirm" required placeholder="Zur Bestätigung LÖSCHEN eingeben">
                <button type="submit" class="btn btn-pink btn-block">Konto endgültig löschen</button>
            </form>
        </section>
    </div>
</div>
<script src="/js/bigtext.js"></script>
<script>
(function () {
    const form = document.getElementById('kosForm');
    if (!form) return;
    const farben = <?= json_encode(array_map(fn($c) => $c['color'], ADVENT_NAMENSFARBEN)) ?>;
    const rahmen = {
        gold: '0 0 0 3px #f5c542, 0 0 14px 4px rgba(245,197,66,.7)',
        eis: '0 0 0 3px #bfeaff, 0 0 14px 4px rgba(120,200,255,.8)',
        wald: '0 0 0 3px #1f6b3f, 0 0 12px 4px rgba(60,170,100,.7)',
        feuer: '0 0 0 3px #ff7a1a, 0 0 16px 6px rgba(255,80,20,.7)',
        sternenhimmel: '0 0 0 3px #1d2a6b, 0 0 18px 6px rgba(160,140,255,.8)',
        krone: '0 0 0 3px #ffd700, 0 0 0 6px #fff3a0, 0 0 18px 8px rgba(255,215,0,.6)',
        schneeflocke: '0 0 0 3px #fff, 0 0 0 6px #d62828, 0 0 16px 6px rgba(255,255,255,.55)'
    };
    const hintergrund = {
        bg_schneenacht: 'linear-gradient(180deg, #1b3556, #0e1c30)',
        bg_lebkuchen: 'linear-gradient(160deg, #5a2e16, #2a140a)',
        bg_nacht: 'radial-gradient(circle at 20% 20%, #1d2a6b, #0b0f2a 70%)',
        bg_tannen: 'linear-gradient(160deg, #0f3d2a, #0a2418)',
        bg_schneefall: 'linear-gradient(180deg, #243b5e, #0b1626)',
        bg_kerzen: 'radial-gradient(circle at 50% 110%, #5a2a0a, #1a0c05 70%)',
        bg_sternschnuppe: 'linear-gradient(180deg, #0b0f2a, #1d1040)',
        bg_lichterkette: 'linear-gradient(160deg, #2a0f2a, #0c1830)'
    };
    const bg = document.getElementById('kosBg');
    const bub = document.getElementById('kosBubble');
    const nm = document.getElementById('kosName');
    function vorschau() {
        const r = form.elements['rahmen'].value;
        const b = form.elements['hintergrund'].value;
        const f = form.elements['farbe'].value;
        bg.style.background = hintergrund[b] || '';
        bub.style.boxShadow = rahmen[r] || 'none';
        nm.style.color = farben[f] || '';
    }
    form.addEventListener('change', vorschau);
    vorschau();
})();
</script>
</body>
</html>
<!-- Version 1.33 -->