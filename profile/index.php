<?php
// Version 1.51
// Profil: Konto-Übersicht, E-Mail ändern (mit Bestätigung), Passwort ändern (nur lokal), Konto löschen.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/prefs_lib.php';
require_once dirname(__DIR__) . '/invite/mail_helper.php';
require_once dirname(__DIR__) . '/referral_lib.php';
require_once dirname(__DIR__) . '/achievements_lib.php';
require_once dirname(__DIR__) . '/i18n.php';
require_once dirname(__DIR__) . '/discord_rollen_lib.php';
require_once dirname(__DIR__) . '/oauth_anmeldung_lib.php';
kr_lang();

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }

$key = (string)$user['id'];
$isLocal = str_starts_with($key, 'local_');
$provider = $isLocal ? t('prof.lokal') : (KR_ANBIETER_NAMEN[login_anbieter($key)] ?? 'Discord');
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
if (!$isLocal && login_anbieter($key) === 'discord') {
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
            $err = t('prof.pw_extern');
        } else {
            $current = $_POST['current'] ?? '';
            $new = $_POST['new'] ?? '';
            $new2 = $_POST['new2'] ?? '';
            $id = (int)substr($key, 6);
            $st = db()->prepare('SELECT password_hash FROM kr_users WHERE id = ?');
            $st->execute([$id]);
            $hash = $st->fetchColumn();
            if (!$hash || !password_verify($current, $hash)) $err = t('prof.pw_falsch');
            elseif (mb_strlen($new) < 8) $err = t('prof.pw_kurz');
            elseif ($new !== $new2) $err = t('prof.pw_ungleich');
            else {
                db()->prepare('UPDATE kr_users SET password_hash = ? WHERE id = ?')
                    ->execute([password_hash($new, PASSWORD_DEFAULT), $id]);
                $msg = t('prof.pw_ok');
            }
        }
    }

    elseif ($action === 'add_local_login') {
        $st = db()->prepare("SELECT 1 FROM kr_links WHERE profile_key = ? AND login_key LIKE 'local_%'");
        $st->execute([$key]);
        $schonLokal = (bool)$st->fetchColumn();
        $lname = trim($_POST['local_name'] ?? '');
        $lpw = $_POST['local_pw'] ?? '';
        $lpw2 = $_POST['local_pw2'] ?? '';
        if ($isLocal) $err = 'Du bist schon mit einem lokalen Konto angemeldet.';
        elseif ($schonLokal) $err = 'Für dieses Konto gibt es schon einen lokalen Login.';
        elseif (!preg_match('/^[A-Za-z0-9_\-]{3,20}$/', $lname)) $err = 'Benutzername: 3 bis 20 Zeichen, nur Buchstaben, Zahlen, _ und -.';
        elseif (mb_strlen($lpw) < 8) $err = t('prof.pw_kurz');
        elseif ($lpw !== $lpw2) $err = t('prof.pw_ungleich');
        else {
            $chk = db()->prepare('SELECT 1 FROM kr_users WHERE username = ?');
            $chk->execute([$lname]);
            if ($chk->fetchColumn()) {
                $err = 'Dieser Benutzername ist schon vergeben.';
            } else {
                db()->prepare('INSERT INTO kr_users (username, password_hash, avatar) VALUES (?, ?, NULL)')
                    ->execute([$lname, password_hash($lpw, PASSWORD_DEFAULT)]);
                $neueId = (int)db()->lastInsertId();
                db()->prepare('INSERT INTO kr_links (login_key, profile_key) VALUES (?, ?)')
                    ->execute(['local_' . $neueId, $key]);
                $msg = 'Lokaler Login eingerichtet. Du kannst dich ab jetzt auch mit Benutzername und Passwort anmelden.';
            }
        }
    }

    elseif ($action === 'change_names') {
        $display = trim($_POST['display_name'] ?? '');
        $handle = strtolower(trim($_POST['handle'] ?? ''));
        if (mb_strlen($display) < 1 || mb_strlen($display) > 32) {
            $err = t('prof.name_laenge');
        } elseif (!preg_match('/^[a-z0-9_.]{3,20}$/', $handle)) {
            $err = t('prof.handle_regel');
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
                $err = t('prof.handle_vergeben');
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
                $msg = t('prof.namen_ok');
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
                $err = t('prof.bild_regel');
            } else {
                $dir = dirname(__DIR__) . '/uploads/avatars';
                if (!is_dir($dir)) mkdir($dir, 0755, true);
                $name = bin2hex(random_bytes(12)) . '.' . $ext;
                if (move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) {
                    $value = '/uploads/avatars/' . $name;
                } else {
                    $err = t('prof.bild_fehler');
                }
            }
        } else {
            $err = t('prof.bild_waehlen');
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
            $msg = t('prof.bild_ok');
        }
    }

    elseif ($action === 'creator_code') {
        $fehler = creator_code_einloesen($key, (string)($_POST['code'] ?? ''));
        if ($fehler === null) { $msg = t('creator.code_ok'); }
        else { $err = t('creator.' . $fehler); }
    }

    elseif ($action === 'creator_profil') {
        $eigenerCreator = creator_by_user($key);
        $fehler = $eigenerCreator ? creator_profil_speichern((int)$eigenerCreator['id'], $_POST) : 'profil_ungueltig';
        if ($fehler === null) {
            $msg = kr_lang() === 'en' ? 'Profile saved.' : 'Profil gespeichert.';
        } else {
            $err = kr_lang() === 'en' ? 'Please choose a valid content language.' : 'Bitte wähle eine gültige Content-Sprache.';
        }
    }

    elseif ($action === 'creator_links') {
        $eigenerCreator = creator_by_user($key);
        if ($eigenerCreator && creator_links_speichern((int)$eigenerCreator['id'], $_POST) === null) {
            $msg = kr_lang() === 'en' ? 'Links saved.' : 'Links gespeichert.';
        } else {
            $err = kr_lang() === 'en'
                ? 'Invalid link: use https and the domain of the platform.'
                : 'Ungültiger Link: nur https und die Domain der Plattform.';
        }
    }

    elseif ($action === 'set_sichtbar') {
        // Erfolgs-Abzeichen ein-/ausblenden: alle an, alle aus, oder einzeln mit Standard für neue Abzeichen
        badge_tabellen_bereit();
        $st = db()->prepare('SELECT badge_code FROM kr_user_badges WHERE user_key = ?');
        $st->execute([$key]);
        $verdient = array_values(array_filter($st->fetchAll(PDO::FETCH_COLUMN), fn($c) => preg_match('/^[a-z0-9_]+$/', (string)$c)));
        $alle = (string)($_POST['alle'] ?? '');
        $setzeAuto = fn(int $wert) => db()->prepare('INSERT INTO kr_badge_einstellung (user_key, auto_an) VALUES (?, ?) ON DUPLICATE KEY UPDATE auto_an = VALUES(auto_an)')->execute([$key, $wert]);
        if ($alle === 'an' || $alle === 'aus') {
            db()->prepare('DELETE FROM kr_badge_wahl WHERE user_key = ?')->execute([$key]);
            $setzeAuto($alle === 'an' ? 1 : 0);
        } else {
            $setzeAuto(isset($_POST['auto_an']) ? 1 : 0);
            $gewaehlt = array_map('strval', (array)($_POST['sichtbar'] ?? []));
            db()->prepare('DELETE FROM kr_badge_wahl WHERE user_key = ?')->execute([$key]);
            $ins = db()->prepare('INSERT INTO kr_badge_wahl (user_key, badge_code, aktiv) VALUES (?, ?, ?)');
            foreach ($verdient as $c) $ins->execute([$key, $c, in_array($c, $gewaehlt, true) ? 1 : 0]);
        }
        $msg = t('prof.abz_sicht_ok');
    }

    elseif ($action === 'set_badge') {
        $picked = array_values(array_unique((array)($_POST['badge'] ?? [])));
        $available = [];
        if ($isLocal) $available[] = 'local';
        foreach ($links as $lk) {
            $a = login_anbieter($lk);
            if ($a !== 'local') $available[] = $a;
        }
        $available = array_values(array_unique($available));
        $valid = array_values(array_intersect($picked, $available));
        if (count($valid) !== count($picked)) {
            $err = t('prof.badge_nicht');
        } else {
            $store = $valid ? implode(',', $valid) : null;
            db()->prepare('UPDATE kr_profiles SET badge = ? WHERE user_key = ?')->execute([$store, $key]);
            discord_rollen_sync($key);
            $profile['badge'] = $store;
            $msg = t('prof.badge_ok');
        }
    }

    elseif ($action === 'set_farbe') {
        // Profilfarbe für den Verlauf: nur gültige Hex-Werte. Die zweite Farbe ist Premium vorbehalten.
        $farbe = strtolower(trim((string)($_POST['profil_farbe'] ?? '')));
        $farbe2 = strtolower(trim((string)($_POST['profil_farbe2'] ?? '')));
        if (!preg_match('/^#[0-9a-f]{6}$/', $farbe)) {
            $err = t('prof.farbe_ungueltig');
        } else {
            $zweite = null;
            if (preg_match('/^#[0-9a-f]{6}$/', $farbe2) && farben_perk($key)) $zweite = $farbe2;
            db()->prepare('UPDATE kr_profiles SET profil_farbe = ?, profil_farbe2 = ? WHERE user_key = ?')->execute([$farbe, $zweite, $key]);
            $profile['profil_farbe'] = $farbe;
            $profile['profil_farbe2'] = $zweite;
            $msg = t('prof.farbe_ok');
        }
    }

    elseif ($action === 'reset_farbe') {
        // Auf den Standard zurücksetzen (beide Farben leer)
        db()->prepare('UPDATE kr_profiles SET profil_farbe = NULL, profil_farbe2 = NULL WHERE user_key = ?')->execute([$key]);
        $profile['profil_farbe'] = null;
        $profile['profil_farbe2'] = null;
        $msg = t('prof.farbe_reset');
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
            $err = t('prof.kos_nicht');
        } else {
            db()->prepare('INSERT INTO kr_profil_auswahl (user_key, rahmen, hintergrund, farbe) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE rahmen = VALUES(rahmen), hintergrund = VALUES(hintergrund), farbe = VALUES(farbe)')->execute([$key, $r, $b, $f]);
            $msg = t('prof.kos_ok');
        }
    }

    elseif ($action === 'unlink') {
        $login = $_POST['login_key'] ?? '';
        if (!in_array($login, linked_logins($key), true) || $login === $key) {
            $err = t('prof.trennen_nicht');
        } else {
            db()->prepare('DELETE FROM kr_links WHERE login_key = ? AND profile_key = ?')->execute([$login, $key]);
            if (ctype_digit((string)$login)) discord_rollen_entfernen((string)$login);
            $msg = t('prof.getrennt');
        }
    }

    elseif ($action === 'change_email') {
        $new = strtolower(trim($_POST['email'] ?? ''));
        if (!filter_var($new, FILTER_VALIDATE_EMAIL) || mb_strlen($new) > 190) {
            $err = t('prof.mail_ungueltig');
        } else {
            $st = db()->prepare('SELECT 1 FROM kr_emails WHERE email = ? AND user_key <> ?');
            $st->execute([$new, $key]);
            if ($st->fetchColumn()) {
                $err = t('prof.mail_vergeben');
            } else {
                $raw = bin2hex(random_bytes(32));
                db()->prepare('INSERT INTO kr_tokens (type, user_key, token_hash, payload, expires_at) VALUES (?, ?, ?, ?, NOW() + INTERVAL 1 DAY)')
                    ->execute(['email', $key, hash('sha256', $raw), json_encode(['email' => $new])]);
                $url = 'https://kittysquiz.app/profile/confirm_email.php?token=' . $raw;
                $text = t('prof.mail_text', ['url' => $url]);
                if (send_app_mail($new, t('prof.mail_betreff'), $text)) {
                    $msg = t('prof.mail_ok');
                } else {
                    $err = t('prof.mail_fehler');
                }
            }
        }
    }

    elseif ($action === 'delete_account') {
        if (trim($_POST['confirm'] ?? '') !== t('prof.loeschen_wort')) {
            $err = t('prof.loeschen_bestaetigen');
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
<html lang="<?= kr_lang() ?>">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars(t('prof.titel')) ?> – <?= htmlspecialchars(defined('APP_NAME') ? APP_NAME : 'KittysQuiz') ?></title>
    <link rel="stylesheet" href="/css/base.css?v=1.4">
    <link rel="stylesheet" href="/css/lobby.css?v=1.1">
<style>
        .profil-layout { display: grid; grid-template-columns: 200px 1fr; gap: 18px; align-items: start; }
        .profil-tabs { position: sticky; top: 12px; display: flex; flex-direction: column; gap: 8px; }
        .profil-tab { display: block; padding: 10px 14px; border-radius: 12px; background: rgba(255,255,255,.08); color: #fff; border: 1px solid rgba(255,255,255,.12); text-decoration: none; font-weight: 600; }
        .profil-tab:hover { background: rgba(255,255,255,.16); }
        .profil-tab.aktiv { background: rgba(124,58,237,.55); border-color: #a78bfa; }
        .profil-vorschau-knopf { background: rgba(255,210,63,.18); border-color: #ffd23f; }
        @media (max-width: 760px) {
            .profil-layout { grid-template-columns: 1fr; }
            .profil-tabs { position: static; flex-direction: row; overflow-x: auto; white-space: nowrap; padding-bottom: 4px; }
        }
    </style>
<?php echo prefs_script_tag(); ?>
</head>
<body>
<div class="page">
    <header class="topbar">
        <div class="brand"><?= htmlspecialchars(t('prof.titel')) ?></div>
        <?= kr_sprach_umschalter() ?>
        <a class="btn btn-ghost btn-small" href="/lobby.php"><?= htmlspecialchars(t('prof.zur_lobby')) ?></a>
    </header>

    <?php if ($msg): ?><div class="card msg" style="margin-bottom:18px;"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="card error" style="margin-bottom:18px;"><?= htmlspecialchars($err) ?></div><?php endif; ?>

    <div class="profil-layout">
        <nav class="profil-tabs">
            <a href="#vorschau" data-tab-btn="vorschau" class="profil-tab profil-vorschau-knopf"><?= htmlspecialchars(t('prof.vorschau_knopf')) ?></a>
            <a href="#konto" data-tab-btn="konto" class="profil-tab"><?= htmlspecialchars(t('prof.tab_konto')) ?></a>
            <a href="#aussehen" data-tab-btn="aussehen" class="profil-tab"><?= htmlspecialchars(t('prof.tab_aussehen')) ?></a>
            <a href="#creator" data-tab-btn="creator" class="profil-tab"><?= htmlspecialchars(t('prof.tab_creator')) ?></a>
            <a href="#einstellungen" data-tab-btn="einstellungen" class="profil-tab"><?= htmlspecialchars(t('prof.tab_einstellungen')) ?></a>
        </nav>
    <div class="stack">
        <section class="card" data-tab="konto">
            <h2><?= htmlspecialchars(t('prof.h_konto')) ?></h2>
            <p><strong><?= htmlspecialchars(t('prof.anzeigename')) ?>:</strong> <?= htmlspecialchars($profile['display_name']) ?></p>
            <p><strong><?= htmlspecialchars(t('prof.benutzername')) ?>:</strong> @<?= htmlspecialchars($profile['handle']) ?></p>
            <p><strong><?= htmlspecialchars(t('prof.anmeldung')) ?>:</strong> <?= htmlspecialchars($provider) ?></p>
            <p><strong><?= htmlspecialchars(t('prof.email')) ?>:</strong> <?= htmlspecialchars($email ?? t('prof.nicht_hinterlegt')) ?></p>
            <p class="muted"><?= htmlspecialchars(t('prof.anbieter_hinweis')) ?></p>
        </section>

        <section class="card" data-tab="aussehen">
            <h2><?= htmlspecialchars(t('prof.h_farbe')) ?></h2>
            <?php $farbe = preg_match('/^#[0-9a-f]{6}$/', (string)($profile['profil_farbe'] ?? '')) ? $profile['profil_farbe'] : '#7c3aed'; ?>
            <p class="muted"><?= htmlspecialchars(t('prof.farbe_text')) ?></p>
            <?php
            // Die zweite Farbe gilt nur mit Recht (Premium, Admin, Developer, VIP). Ohne Recht zeigt die Seite den Standard.
            $istPremium = farben_perk($key);
            $farbe2 = ($istPremium && preg_match('/^#[0-9a-f]{6}$/', (string)($profile['profil_farbe2'] ?? ''))) ? $profile['profil_farbe2'] : '#14233b';
            ?>
            <div style="height:48px;border-radius:12px;background:linear-gradient(90deg,<?= htmlspecialchars($farbe) ?>,<?= htmlspecialchars($farbe2) ?>);margin-bottom:10px"></div>
            <form method="post" class="invite-form">
                <input type="hidden" name="action" value="set_farbe">
                <label><?= htmlspecialchars(t('prof.farbe1')) ?> <input type="color" name="profil_farbe" value="<?= htmlspecialchars($farbe) ?>"></label>
                <?php if ($istPremium): ?>
                    <label><?= htmlspecialchars(t('prof.farbe2')) ?> <input type="color" name="profil_farbe2" value="<?= htmlspecialchars($farbe2) ?>"></label>
                <?php else: ?>
                    <p class="muted"><?= htmlspecialchars(t('prof.farbe2_hinweis')) ?></p>
                <?php endif; ?>
                <button type="submit" class="btn"><?= htmlspecialchars(t('prof.farbe_speichern')) ?></button>
            </form>
            <form method="post" class="invite-form" style="margin-top:8px">
                <input type="hidden" name="action" value="reset_farbe">
                <button type="submit" class="btn"><?= htmlspecialchars(t('prof.standard_reset')) ?></button>
            </form>
        </section>

        <section class="card" data-tab="aussehen">
            <h2><?= htmlspecialchars(t('prof.h_kosmetik')) ?></h2>
            <?php
            $kOpt = kosmetik_optionen($key);
            $kAkt = kosmetik_aktiv($key);
            $kleer = !$kOpt['rahmen'] && !$kOpt['hintergrund'] && !$kOpt['farbe'];
            ?>
            <p class="muted"><?= htmlspecialchars(t('prof.kos_text')) ?></p>
            <?php if ($kleer): ?>
                <p class="muted"><?= htmlspecialchars(t('prof.kos_leer')) ?></p>
            <?php else: ?>
            <style>
                .kos-vorschau-bg { position: relative; display: flex; align-items: center; gap: 14px; min-height: 110px; padding: 18px; border-radius: 16px; border: 1px solid rgba(255,255,255,.1); background: linear-gradient(180deg, #14233b, #0b1626); transition: background .3s; }
                .kos-bubble { flex: 0 0 auto; width: 64px; height: 64px; border-radius: 50%; overflow: hidden; border: 2px solid rgba(255,255,255,.2); transition: box-shadow .3s; }
                .kos-bubble img { width: 100%; height: 100%; object-fit: cover; display: block; }
                .kos-name { font-size: 20px; font-weight: 800; color: #fff; transition: color .3s; word-break: break-word; }
            </style>
            <div class="kos-vorschau-bg" id="kosBg" aria-label="<?= htmlspecialchars(t('prof.vorschau'), ENT_QUOTES) ?>">
                <span class="kos-bubble" id="kosBubble"><img src="<?= htmlspecialchars(kr_avatar($key, $user['avatar'] ?? null)) ?>" alt=""></span>
                <span class="kos-name" id="kosName"><?= htmlspecialchars($user['name'] ?? $user['username'] ?? '') ?><?= in_array('krone', user_designs($key), true) ? ' 👑' : '' ?></span>
            </div>
            <p class="muted"><?= htmlspecialchars(t('prof.vorschau_text')) ?></p>
            <form method="post" class="invite-form" id="kosForm">
                <input type="hidden" name="action" value="set_kosmetik">
                <label><?= htmlspecialchars(t('prof.rahmen')) ?>
                    <select name="rahmen">
                        <option value="" <?= $kAkt['rahmen'] === null ? 'selected' : '' ?>><?= htmlspecialchars(t('prof.keiner')) ?></option>
                        <?php foreach ($kOpt['rahmen'] as $code => $label): ?>
                            <option value="<?= htmlspecialchars($code) ?>" <?= ($kAkt['rahmen'] ?? '') === $code ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label><?= htmlspecialchars(t('prof.hintergrund')) ?>
                    <select name="hintergrund">
                        <option value="" <?= $kAkt['hintergrund'] === null ? 'selected' : '' ?>><?= htmlspecialchars(t('prof.keiner')) ?></option>
                        <?php foreach ($kOpt['hintergrund'] as $code => $label): ?>
                            <option value="<?= htmlspecialchars($code) ?>" <?= ($kAkt['hintergrund'] ?? '') === $code ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label><?= htmlspecialchars(t('prof.namensfarbe')) ?>
                    <select name="farbe">
                        <option value="" <?= $kAkt['farbe'] === null ? 'selected' : '' ?>><?= htmlspecialchars(t('prof.keine')) ?></option>
                        <?php foreach ($kOpt['farbe'] as $code => $label): ?>
                            <option value="<?= htmlspecialchars($code) ?>" <?= ($kAkt['farbe'] ?? '') === $code ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="submit" class="btn"><?= htmlspecialchars(t('prof.speichern')) ?></button>
            </form>
            <?php endif; ?>
        </section>

        <section class="card" data-tab="aussehen">
            <h2><?= htmlspecialchars(t('prof.h_badge')) ?></h2>
            <p class="muted"><?= htmlspecialchars(t('prof.badge_text')) ?></p>
            <?php
            $badgeOptions = [];
            if ($isLocal) $badgeOptions['local'] = t('prof.lokal');
            $vorhanden = [];
            foreach ($links as $lk) {
                $a = login_anbieter($lk);
                if ($a !== 'local') $vorhanden[$a] = true;
            }
            foreach (KR_ANBIETER_NAMEN as $a => $an) {
                if (isset($vorhanden[$a])) $badgeOptions[$a] = $an;
            }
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
                <button type="submit" class="btn btn-block"><?= htmlspecialchars(t('prof.badge_speichern')) ?></button>
            </form>

            <h3 style="margin-top:22px;"><?= htmlspecialchars(t('prof.h_abz_sicht')) ?></h3>
            <p class="muted"><?= htmlspecialchars(t('prof.abz_sicht_text')) ?></p>
            <?php
            badge_tabellen_bereit();
            $eigeneAbz = [];
            try {
                $eg = db()->prepare('SELECT badge_code FROM kr_user_badges WHERE user_key = ?');
                $eg->execute([$key]);
                $eigeneAbz = array_values(array_filter($eg->fetchAll(PDO::FETCH_COLUMN), fn($c) => preg_match('/^[a-z0-9_]+$/', (string)$c)));
            } catch (Throwable $e) {
            }
            $sichtbarJetzt = badge_sichtbar_liste($key);
            $autoAnJetzt = true;
            try {
                $ag = db()->prepare('SELECT auto_an FROM kr_badge_einstellung WHERE user_key = ?');
                $ag->execute([$key]);
                $av = $ag->fetchColumn();
                if ($av !== false) $autoAnJetzt = (bool)$av;
            } catch (Throwable $e) {
            }
            ?>
            <?php if (!$eigeneAbz): ?>
                <p class="muted"><?= htmlspecialchars(t('prof.abz_keine')) ?></p>
            <?php else: ?>
                <form method="post" class="invite-form">
                    <input type="hidden" name="action" value="set_sichtbar">
                    <label class="remember">
                        <input type="checkbox" name="auto_an" <?= $autoAnJetzt ? 'checked' : '' ?>>
                        <?= htmlspecialchars(t('prof.abz_auto')) ?>
                    </label>
                    <?php foreach ($eigeneAbz as $c): ?>
                        <label class="remember">
                            <input type="checkbox" name="sichtbar[]" value="<?= htmlspecialchars($c) ?>" <?= in_array($c, $sichtbarJetzt, true) ? 'checked' : '' ?>>
                            <?= htmlspecialchars(badge_name($c)) ?>
                        </label>
                    <?php endforeach; ?>
                    <button type="submit" class="btn btn-block"><?= htmlspecialchars(t('prof.abz_speichern')) ?></button>
                </form>
                <form method="post" style="display:flex;gap:10px;margin-top:10px;flex-wrap:wrap;">
                    <input type="hidden" name="action" value="set_sichtbar">
                    <button type="submit" name="alle" value="an" class="btn btn-ghost btn-small"><?= htmlspecialchars(t('prof.abz_alle_an')) ?></button>
                    <button type="submit" name="alle" value="aus" class="btn btn-ghost btn-small"><?= htmlspecialchars(t('prof.abz_alle_aus')) ?></button>
                </form>
            <?php endif; ?>
        </section>

        <section class="card" data-tab="creator">
            <h2><?= htmlspecialchars(t('prof.h_freunde')) ?></h2>
            <?php
            $refKey = (string)($user['id'] ?? '');
            $refCode = referral_code_for($refKey);
            $refUrl = 'https://kittysquiz.app/index.php?ref=' . $refCode;
            ?>
            <p class="muted"><?= htmlspecialchars(t('prof.ref_text', ['min' => REFERRAL_MIN_QUIZ, 'tage' => REFERRAL_TAGE])) ?></p>
            <p><input type="text" readonly value="<?= htmlspecialchars($refUrl, ENT_QUOTES, 'UTF-8') ?>" style="width:100%" onclick="this.select()"></p>
            <p class="muted"><?= premium_active($refKey) ? t('prof.premium_aktiv') : t('prof.premium_kein') ?></p>
        </section>

        <section class="card" data-tab="konto">
            <h2><?= htmlspecialchars(t('prof.h_api')) ?></h2>
            <p class="muted"><?= htmlspecialchars(t('prof.api_text')) ?></p>
            <a class="btn btn-small" href="/profile/api_keys.php"><?= htmlspecialchars(t('prof.api_verwalten')) ?></a>
        </section>

        <section class="card" data-tab="konto">
            <h2><?= htmlspecialchars(t('prof.h_verbunden')) ?></h2>
            <p class="muted"><?= htmlspecialchars(t('prof.verbunden_text')) ?></p>
            <?php foreach (linked_logins($key) as $lk):
                $lp = login_anbieter($lk) === 'local' ? t('prof.lokal') : (KR_ANBIETER_NAMEN[login_anbieter($lk)] ?? 'Discord');
            ?>
                <div class="room" style="margin-bottom:8px;">
                    <div><strong><?= htmlspecialchars($lp) ?></strong><?= $lk === $key ? ' <span class="muted">(' . htmlspecialchars(t('prof.hauptkonto')) . ')</span>' : '' ?></div>
                    <?php if (!str_starts_with($lk, 'local_')): ?>
                        <a class="btn btn-ghost btn-small" href="/profile/link.php?provider=<?= htmlspecialchars(login_anbieter($lk)) ?>"><?= htmlspecialchars(t('prof.bild_aktualisieren')) ?></a>
                    <?php endif; ?>
                    <?php if ($lk !== $key): ?>
                        <form method="post" class="inline" onsubmit="return confirm(<?= htmlspecialchars(json_encode(t('prof.trennen_frage')), ENT_QUOTES) ?>);">
                            <input type="hidden" name="action" value="unlink">
                            <input type="hidden" name="login_key" value="<?= htmlspecialchars($lk) ?>">
                            <button class="btn btn-ghost btn-small" type="submit"><?= htmlspecialchars(t('prof.trennen')) ?></button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            <div class="links" style="margin-top:10px;">
                <?php
                // Verbinden-Schaltflächen: nur für Anbieter, die noch nicht verbunden sind
                $vorhanden = [];
                foreach ($links as $lk) $vorhanden[login_anbieter($lk)] = true;
                $verbindbar = ['discord', 'google', 'vector', 'github', 'steam', 'twitch', 'facebook', 'tiktok', 'spotify', 'epic'];
                foreach ($verbindbar as $a) {
                    if (isset($vorhanden[$a])) continue;
                    if (in_array($a, ['github', 'steam', 'twitch', 'facebook', 'tiktok', 'spotify', 'epic'], true) && !oauth_anbieter_aktiv($a)) continue;
                    echo '<a class="btn btn-small" href="/profile/link.php?provider=' . $a . '">' . htmlspecialchars(t('prof.' . $a . '_verbinden')) . '</a>';
                }
                ?>
            </div>
        </section>

        <section class="card" data-tab="creator">
            <h2><?= htmlspecialchars(t('creator.h_code')) ?></h2>
            <p class="muted"><?= htmlspecialchars(t('creator.code_text')) ?></p>
            <form method="post" class="invite-form">
                <input type="hidden" name="action" value="creator_code">
                <input type="text" name="code" maxlength="32" placeholder="<?= htmlspecialchars(t('creator.code_platz'), ENT_QUOTES) ?>">
                <button type="submit" class="btn btn-block"><?= htmlspecialchars(t('creator.einloesen')) ?></button>
            </form>
            <?php if ($eigenerCreator = creator_by_user($key)): ?>
                <p style="margin-top:10px;"><a class="btn btn-small" href="/profile/creator.php"><?= htmlspecialchars(t('creator.gestalten')) ?></a></p>
                <h3 style="margin-top:18px;"><?= kr_lang() === 'en' ? 'Your links' : 'Deine Links' ?></h3>
                <p class="muted"><?= kr_lang() === 'en' ? 'Only https links to the platform. Leave a field empty to remove it.' : 'Nur https-Links zur Plattform. Ein leeres Feld entfernt den Link.' ?></p>
                <?php $creatorLinks = creator_links_laden((int)$eigenerCreator['id']); ?>
                <form method="post" class="invite-form">
                    <input type="hidden" name="action" value="creator_links">
                    <?php foreach (array_keys(KR_CREATOR_PLATTFORMEN) as $pl): ?>
                        <label><?= htmlspecialchars(ucfirst($pl)) ?>
                            <input type="url" name="links[<?= htmlspecialchars($pl) ?>]" maxlength="255" placeholder="https://" value="<?= htmlspecialchars($creatorLinks[$pl] ?? '') ?>">
                        </label>
                    <?php endforeach; ?>
                    <button type="submit" class="btn btn-block"><?= kr_lang() === 'en' ? 'Save links' : 'Links speichern' ?></button>
                </form>
                <h3 style="margin-top:18px;"><?= kr_lang() === 'en' ? 'Your profile on the social page' : 'Dein Profil auf der Social-Seite' ?></h3>
                <form method="post" class="invite-form">
                    <input type="hidden" name="action" value="creator_profil">
                    <label><?= kr_lang() === 'en' ? 'Description (German)' : 'Beschreibung (Deutsch)' ?>
                        <textarea name="beschreibung_de" maxlength="300" rows="3"><?= htmlspecialchars($eigenerCreator['beschreibung_de'] ?? '') ?></textarea>
                    </label>
                    <label><?= kr_lang() === 'en' ? 'Description (English)' : 'Beschreibung (Englisch)' ?>
                        <textarea name="beschreibung_en" maxlength="300" rows="3"><?= htmlspecialchars($eigenerCreator['beschreibung_en'] ?? '') ?></textarea>
                    </label>
                    <label><?= kr_lang() === 'en' ? 'Content language' : 'Content-Sprache' ?>
                        <select name="content_sprache">
                            <?php foreach (KR_CREATOR_CONTENT_SPRACHEN as $schl => $name): ?>
                                <option value="<?= htmlspecialchars($schl) ?>" <?= (($eigenerCreator['content_sprache'] ?? 'de') === $schl) ? 'selected' : '' ?>><?= htmlspecialchars($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <button type="submit" class="btn btn-block"><?= kr_lang() === 'en' ? 'Save profile' : 'Profil speichern' ?></button>
                </form>
            <?php endif; ?>
        </section>

        <section class="card" data-tab="konto">
            <h2><?= htmlspecialchars(t('prof.h_namen')) ?></h2>
            <p class="muted"><?= htmlspecialchars(t('prof.namen_text')) ?><?= $isLocal ? ' ' . htmlspecialchars(t('prof.namen_text_lokal')) : '' ?></p>
            <form method="post" class="invite-form">
                <input type="hidden" name="action" value="change_names">
                <input type="text" name="display_name" required maxlength="32" value="<?= htmlspecialchars($profile['display_name']) ?>" placeholder="<?= htmlspecialchars(t('prof.anzeigename'), ENT_QUOTES) ?>">
                <input type="text" name="handle" required minlength="3" maxlength="20" pattern="[a-zA-Z0-9_.]{3,20}" value="<?= htmlspecialchars($profile['handle']) ?>" placeholder="<?= htmlspecialchars(t('prof.benutzername'), ENT_QUOTES) ?>">
                <button type="submit" class="btn btn-block"><?= htmlspecialchars(t('prof.speichern')) ?></button>
            </form>
        </section>

        <section class="card" data-tab="aussehen">
            <h2><?= htmlspecialchars(t('prof.h_bild')) ?></h2>
            <p><img src="<?= htmlspecialchars(kr_avatar($key, $user['avatar'] ?? null)) ?>" alt="" style="width:96px;height:96px;border-radius:50%;object-fit:cover;border:3px solid var(--mint);"></p>
            <form method="post" enctype="multipart/form-data" class="invite-form">
                <input type="hidden" name="action" value="set_avatar">

                <?php
                $hist = db()->prepare('SELECT id, avatar FROM kr_avatar_history WHERE user_key = ? ORDER BY created_at DESC, id DESC');
                $hist->execute([$key]);
                $history = $hist->fetchAll();
                ?>
                <?php if ($history): ?>
                    <p class="muted" style="margin:8px 0 4px;"><?= htmlspecialchars(t('prof.bisherige')) ?></p>
                    <div style="display:flex;gap:10px;flex-wrap:wrap;">
                        <?php foreach ($history as $h): ?>
                            <label style="cursor:pointer;">
                                <input type="radio" name="avatar_choice" value="hist:<?= (int)$h['id'] ?>" style="display:none;">
                                <img src="<?= htmlspecialchars($h['avatar']) ?>" alt="" style="width:56px;height:56px;border-radius:50%;object-fit:cover;border:2px solid transparent;">
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <p class="muted" style="margin:8px 0 4px;"><?= htmlspecialchars(t('prof.standardbilder')) ?></p>
                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    <?php foreach (linked_logins($key) as $lk):
                        $lu = linked_avatar_url($key, $lk);
                        if (!$lu) continue;
                        $lp = login_anbieter($lk) === 'local' ? t('prof.lokal_kurz') : (KR_ANBIETER_NAMEN[login_anbieter($lk)] ?? 'Discord');
                    ?>
                        <label style="cursor:pointer;" title="<?= htmlspecialchars(t('prof.mein_bild', ['name' => $lp])) ?>">
                            <input type="radio" name="avatar_choice" value="provider:<?= htmlspecialchars($lk) ?>" style="display:none;">
                            <img src="<?= htmlspecialchars($lu) ?>" alt="<?= htmlspecialchars(t('prof.mein_bild', ['name' => $lp])) ?>" style="width:56px;height:56px;border-radius:50%;object-fit:cover;border:2px solid transparent;">
                        </label>
                    <?php endforeach; ?>
                    <?php foreach (avatar_presets() as $n => $pathPreset): ?>
                        <label style="cursor:pointer;">
                            <input type="radio" name="avatar_choice" value="preset:<?= htmlspecialchars(basename($pathPreset)) ?>" style="display:none;">
                            <img src="<?= htmlspecialchars($pathPreset) ?>" alt="<?= htmlspecialchars(t('prof.standardbild', ['nr' => $n + 1])) ?>" style="width:56px;height:56px;border-radius:50%;border:2px solid transparent;">
                        </label>
                    <?php endforeach; ?>
                </div>

                <p class="muted" style="margin:8px 0 4px;"><?= htmlspecialchars(t('prof.oder_bild')) ?></p>
                <label class="remember"><input type="radio" name="avatar_choice" value="upload"> <?= htmlspecialchars(t('prof.bild_hochladen')) ?></label>
                <input type="file" name="avatar_file" accept="image/png,image/jpeg,image/gif,image/webp">

                <button type="submit" class="btn btn-block"><?= htmlspecialchars(t('prof.bild_speichern')) ?></button>
            </form>
        </section>

        <section class="card" data-tab="einstellungen">
            <h2><?= htmlspecialchars(t('prof.h_mail')) ?></h2>
            <p class="muted"><?= htmlspecialchars(t('prof.mail_text_hinweis')) ?></p>
            <form method="post" class="invite-form">
                <input type="hidden" name="action" value="change_email">
                <input type="email" name="email" required maxlength="190" placeholder="<?= htmlspecialchars(t('prof.mail_neu'), ENT_QUOTES) ?>">
                <button type="submit" class="btn btn-block"><?= htmlspecialchars(t('prof.link_schicken')) ?></button>
            </form>
        </section>

        <?php if ($isLocal): ?>
        <section class="card" data-tab="einstellungen">
            <h2><?= htmlspecialchars(t('prof.h_pw')) ?></h2>
            <form method="post" class="invite-form">
                <input type="hidden" name="action" value="change_password">
                <input type="password" name="current" required placeholder="<?= htmlspecialchars(t('prof.pw_aktuell'), ENT_QUOTES) ?>" autocomplete="current-password">
                <input type="password" name="new" required minlength="8" placeholder="<?= htmlspecialchars(t('prof.pw_neu'), ENT_QUOTES) ?>" autocomplete="new-password">
                <input type="password" name="new2" required minlength="8" placeholder="<?= htmlspecialchars(t('prof.pw_wiederholen'), ENT_QUOTES) ?>" autocomplete="new-password">
                <button type="submit" class="btn btn-block"><?= htmlspecialchars(t('prof.pw_aendern')) ?></button>
            </form>
        </section>
        <?php endif; ?>

        <section class="card" data-tab="einstellungen" style="margin-bottom:18px;">
                    <h2>Meine Daten</h2>
                    <p class="muted">Du kannst eine Kopie deiner gespeicherten Daten anfordern. Wir schicken dir den Download-Link per E-Mail.</p>
                    <p><a class="btn btn-small" href="/profile/datenexport.php">Daten anfordern</a></p>
                </section>

        <section class="card" data-tab="einstellungen">
            <h2><?= htmlspecialchars(t('prof.h_loeschen')) ?></h2>
            <p class="muted"><?= htmlspecialchars(t('prof.loeschen_text')) ?></p>
            <form method="post" class="invite-form" onsubmit="return confirm(<?= htmlspecialchars(json_encode(t('prof.loeschen_frage')), ENT_QUOTES) ?>);">
                <input type="hidden" name="action" value="delete_account">
                <input type="text" name="confirm" required placeholder="<?= htmlspecialchars(t('prof.loeschen_platzhalter'), ENT_QUOTES) ?>">
                <button type="submit" class="btn btn-pink btn-block"><?= htmlspecialchars(t('prof.loeschen_knopf')) ?></button>
            </form>
        </section>

        <?php $prefsP = prefs_get($key); ?>
        <section class="card" data-tab="einstellungen" id="einstellungen">
            <h2><?= htmlspecialchars(t('prefs.h_einstellungen')) ?></h2>
            <form method="post" action="/prefs_save.php" class="invite-form">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars(prefs_csrf()) ?>">
                <input type="hidden" name="zurueck" value="/profile/index.php#einstellungen">
                <label><input type="checkbox" name="farbenblind" <?= $prefsP['farbenblind'] ? 'checked' : '' ?>> <?= htmlspecialchars(t('prefs.farbenblind')) ?></label>
                <label><input type="checkbox" name="vorlesen" <?= $prefsP['vorlesen'] ? 'checked' : '' ?>> <?= htmlspecialchars(t('prefs.vorlesen')) ?></label>
                <label for="boardSize"><?= htmlspecialchars(t('prefs.board_size')) ?>
                    <select id="boardSize" name="board_size">
                        <option value="auto" <?= $prefsP['board_size'] === 'auto' ? 'selected' : '' ?>><?= htmlspecialchars(t('prefs.board_auto')) ?></option>
                        <option value="compact" <?= $prefsP['board_size'] === 'compact' ? 'selected' : '' ?>><?= htmlspecialchars(t('prefs.board_compact')) ?></option>
                        <option value="large" <?= $prefsP['board_size'] === 'large' ? 'selected' : '' ?>><?= htmlspecialchars(t('prefs.board_large')) ?></option>
                    </select>
                </label>
                <button type="submit" class="btn btn-block"><?= htmlspecialchars(t('prefs.speichern')) ?></button>
            </form>
            <?php
            $stLokal = db()->prepare("SELECT 1 FROM kr_links WHERE profile_key = ? AND login_key LIKE 'local_%'");
            $stLokal->execute([$key]);
            if (!$isLocal && !$stLokal->fetchColumn()):
            ?>
            <h3 style="margin-top:18px;">Lokaler Login</h3>
            <p class="muted">Du kannst zusätzlich einen Benutzernamen und ein Passwort einrichten. Dein Discord-Login und dein Profil bleiben dabei unverändert.</p>
            <form method="post" class="invite-form">
                <input type="hidden" name="action" value="add_local_login">
                <input type="text" name="local_name" maxlength="20" placeholder="Benutzername" required>
                <input type="password" name="local_pw" minlength="8" placeholder="Passwort (mind. 8 Zeichen)" required autocomplete="new-password">
                <input type="password" name="local_pw2" minlength="8" placeholder="Passwort wiederholen" required autocomplete="new-password">
                <button type="submit" class="btn btn-block">Lokalen Login einrichten</button>
            </form>
            <?php endif; ?>
            <h3 style="margin-top:18px;"><?= kr_lang() === 'en' ? 'Language' : 'Sprache' ?></h3>
            <p>
                <a class="btn btn-small" href="/profile/index.php?lang=de#einstellungen">Deutsch</a>
                <a class="btn btn-small" href="/profile/index.php?lang=en#einstellungen">English</a>
            </p>
        </section>

        <section class="card" data-tab="vorschau">
            <h2><?= htmlspecialchars(t('prof.vorschau_titel')) ?></h2>
            <?php
            require_once dirname(__DIR__) . '/spieler_id_lib.php';
            if (empty($_SESSION['sid_csrf'])) $_SESSION['sid_csrf'] = bin2hex(random_bytes(16));
            $meineSpielerId = spieler_id_fuer($key);
            ?>
            <p class="muted">Deine Spieler-ID: <strong style="font-size:18px;letter-spacing:1px;color:#fff;"><?= htmlspecialchars($meineSpielerId) ?></strong></p>
            <form method="post" action="/profile/spieler_id_neu.php" style="margin-bottom:12px;" onsubmit="return confirm('Neue Spieler-ID erzeugen? Die alte ID funktioniert danach nicht mehr.');">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['sid_csrf']) ?>">
                <button type="submit" class="btn btn-ghost btn-small">Neue Spieler-ID erzeugen</button>
            </form>
            <iframe src="/profile/spieler.php?embed=1&handle=<?= urlencode((string)$profile['handle']) ?>" style="width:100%;height:900px;border:0;border-radius:12px;background:transparent;"></iframe>
        </section>
    </div>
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
<script>
(function () {
    const knoepfe = [...document.querySelectorAll('[data-tab-btn]')];
    const abschnitte = [...document.querySelectorAll('section[data-tab]')];
    const namen = knoepfe.map(b => b.dataset.tabBtn);
    function zeige(name) {
        if (!namen.includes(name)) name = 'konto';
        abschnitte.forEach(a => { a.style.display = a.dataset.tab === name ? '' : 'none'; });
        knoepfe.forEach(b => b.classList.toggle('aktiv', b.dataset.tabBtn === name));
        try { sessionStorage.setItem('profilTab', name); } catch (e) {}
    }
    knoepfe.forEach(b => b.addEventListener('click', e => {
        e.preventDefault();
        history.replaceState(null, '', '#' + b.dataset.tabBtn);
        zeige(b.dataset.tabBtn);
    }));
    let start = location.hash.replace('#', '');
    if (!start) { try { start = sessionStorage.getItem('profilTab') || ''; } catch (e) {} }
    zeige(start || 'konto');
})();
</script>
</body>
</html>
<!-- Version 1.39 -->