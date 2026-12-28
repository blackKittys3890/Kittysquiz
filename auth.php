<?php
// Version 1.24
require_once __DIR__ . '/errors_lib.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/coins_lib.php';
require_once __DIR__ . '/tester_lib.php';
// Gemeinsame Anmelde-Hilfen: „Angemeldet bleiben“ und E-Mail-Pflicht.

const REMEMBER_DAYS = 30;
const REMEMBER_COOKIE = 'kr_remember';

function auth_email_for(string $key): ?string
{
    $st = db()->prepare('SELECT email FROM kr_emails WHERE user_key = ?');
    $st->execute([$key]);
    $e = $st->fetchColumn();
    return $e === false ? null : $e;
}

function auth_has_email(): bool
{
    $u = $_SESSION['discord_user'] ?? null;
    // Testkonten brauchen keine E-Mail (sie werden über das Entwickler-Konto angemeldet)
    if ($u && !empty($u['test'])) return true;
    return $u && auth_email_for((string)$u['id']) !== null;
}

// Nicht angemeldet: nichts tun. Angemeldet ohne E-Mail: zur Eingabe schicken.
function require_email(): void
{
    if (empty($_SESSION['discord_user'])) return;
    if (basename($_SERVER['SCRIPT_NAME']) === 'email_setzen.php') return;
    if (!auth_has_email()) {
        header('Location: /email_setzen.php');
        exit;
    }
}

// Merkt die Anmeldung für 30 Tage (nur Hash des Schlüssels in der Datenbank)
function remember_set(array $user): void
{
    $raw = bin2hex(random_bytes(32));
    db()->prepare('INSERT INTO kr_remember (user_key, token_hash, payload, expires_at) VALUES (?, ?, ?, NOW() + INTERVAL ' . (int)REMEMBER_DAYS . ' DAY)')
        ->execute([(string)$user['id'], hash('sha256', $raw), json_encode($user, JSON_UNESCAPED_UNICODE)]);
    setcookie(REMEMBER_COOKIE, $raw, [
        'expires' => time() + REMEMBER_DAYS * 86400,
        'path' => '/',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

// Stellt die Sitzung aus dem Merk-Cookie wieder her
function remember_restore(): void
{
    if (!empty($_SESSION['discord_user']) || empty($_COOKIE[REMEMBER_COOKIE])) return;
    $st = db()->prepare('SELECT payload FROM kr_remember WHERE token_hash = ? AND expires_at > NOW()');
    $st->execute([hash('sha256', $_COOKIE[REMEMBER_COOKIE])]);
    $payload = $st->fetchColumn();
    if (!$payload) return;
    $user = json_decode($payload, true);
    if (!is_array($user)) return;
    $user['id'] = canonical_key((string)$user['id']);
    session_regenerate_id(true);
    $_SESSION['discord_user'] = $user;
    // Rotation: der alte Merk-Eintrag wird ersetzt, ein gestohlenes Cookie ist danach wertlos
    db()->prepare('DELETE FROM kr_remember WHERE token_hash = ?')->execute([hash('sha256', $_COOKIE[REMEMBER_COOKIE])]);
    remember_set($user);
}

// Beim Abmelden: Merk-Eintrag und Cookie löschen
function remember_clear(): void
{
    if (!empty($_COOKIE[REMEMBER_COOKIE])) {
        db()->prepare('DELETE FROM kr_remember WHERE token_hash = ?')
            ->execute([hash('sha256', $_COOKIE[REMEMBER_COOKIE])]);
    }
    setcookie(REMEMBER_COOKIE, '', ['expires' => 1, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
}

// Admin: Eintrag in kr_admins
function auth_is_admin(): bool
{
    $u = $_SESSION['discord_user'] ?? null;
    if (!$u) return false;
    $st = db()->prepare('SELECT 1 FROM kr_admins WHERE user_key = ?');
    $st->execute([(string)$u['id']]);
    return (bool)$st->fetchColumn();
}

function auth_can_view_php_errors(): bool
{
    $currentKey = (string)($_SESSION['discord_user']['id'] ?? '');
    $realUser = $_SESSION['dev_return'] ?? $_SESSION['discord_user'] ?? null;
    $realKey = is_array($realUser) ? (string)($realUser['id'] ?? '') : '';
    if ($currentKey === '' && $realKey === '') return false;

    $currentKey = $currentKey !== '' ? $currentKey : $realKey;
    $realKey = $realKey !== '' ? $realKey : $currentKey;

    try {
        $st = db()->prepare("SELECT EXISTS (
            SELECT 1 FROM kr_admins WHERE user_key IN (?, ?)
            UNION ALL
            SELECT 1 FROM kr_roles WHERE user_key = ? AND role = 'developer'
        )");
        $st->execute([$currentKey, $realKey, $realKey]);
        return (bool)$st->fetchColumn();
    } catch (Throwable $e) {
        error_log('PHP error visibility check failed: ' . $e->getMessage());
        return false;
    }
}

if (function_exists('kr_errors_set_display')) {
    kr_errors_set_display(auth_can_view_php_errors());
}

function kr_room_hosts_ensure(): void
{
    static $tableReady = false;
    if ($tableReady) return;
    try {
        db()->query('SELECT 1 FROM kr_room_hosts LIMIT 0');
    } catch (PDOException $e) {
        $sqlState = (string)($e->errorInfo[0] ?? $e->getCode());
        $driverCode = (int)($e->errorInfo[1] ?? 0);
        if ($sqlState !== '42S02' && $driverCode !== 1146) throw $e;
        db()->exec("CREATE TABLE IF NOT EXISTS kr_room_hosts (
            room_id INT NOT NULL,
            discord_id VARCHAR(64) NOT NULL,
            added_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (room_id, discord_id),
            KEY (discord_id)
        ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
    $tableReady = true;
}

function kr_room_is_host(int $roomId, string $userId, string $ownerId): bool
{
    if (($_GET['host_display'] ?? '') === '1') return false;
    if ($userId === $ownerId) return true;

    kr_room_hosts_ensure();
    $st = db()->prepare('SELECT 1 FROM kr_room_hosts WHERE room_id = ? AND discord_id = ?');
    $st->execute([$roomId, $userId]);
    return (bool)$st->fetchColumn();
}

// Modus aktiv? Fehlt der Eintrag, gilt er als aktiv.
function mode_enabled(string $key): bool
{
    $st = db()->prepare('SELECT enabled FROM kr_modes WHERE mode_key = ?');
    $st->execute([$key]);
    $v = $st->fetchColumn();
    return $v === false ? true : (bool)$v;
}

// Admins und Developer dürfen Kategorien für ausgeschaltete Modi (Test) anlegen und nutzen
function kr_darf_testmodi(): bool
{
    if (auth_is_admin()) return true;
    $me = (string)($_SESSION['discord_user']['id'] ?? '');
    if ($me === '') return false;
    $st = db()->prepare("SELECT 1 FROM kr_roles WHERE user_key = ? AND role = 'developer'");
    $st->execute([$me]);
    return (bool)$st->fetchColumn();
}

// Modi für die Kategorien-Auswahl: ausgeschaltete Modi nur für Admins und Developer, mit Zusatz (Test)
function kr_modi_fuer_kategorien(array $modi): array
{
    $out = [];
    foreach ($modi as $key => $label) {
        $an = mode_enabled($key);
        if (!$an && !kr_darf_testmodi()) continue;
        $out[$key] = $label . ($an ? '' : ' (Test)');
    }
    return $out;
}

// Darf dieser Nutzer den Modus wählen? Admins dürfen alles.
function mode_selectable(string $key): bool
{
    $me = (string)($_SESSION['discord_user']['id'] ?? '');
    // Tester sehen nur ausgeschaltete Modi, die der Admin für Tester freigegeben hat
    return mode_enabled($key) || auth_is_admin() || (kr_ist_tester($me) && kr_tester_darf_modus($key));
}

// E-Mail vom Anbieter (Discord/Google) übernehmen, aber nur wenn sie bestätigt, frei und noch nicht hinterlegt ist
function auth_store_provider_email(string $key, string $email, bool $verified): void
{
    if (!$verified || !filter_var($email, FILTER_VALIDATE_EMAIL)) return;
    $email = strtolower($email);
    if (auth_email_for($key) !== null) return;
    $st = db()->prepare('SELECT 1 FROM kr_emails WHERE email = ?');
    $st->execute([$email]);
    if ($st->fetchColumn()) return;
    db()->prepare('INSERT INTO kr_emails (user_key, email) VALUES (?, ?)')->execute([$key, $email]);
}

// Merk-Wunsch aus dem Anmeldeformular (per Cookie, vor dem Anbieter-Login gesetzt)
function remember_wanted(): bool
{
    $on = ($_COOKIE['kr_remember_pref'] ?? '') === '1';
    setcookie('kr_remember_pref', '', ['expires' => 1, 'path' => '/', 'secure' => true, 'samesite' => 'Lax']);
    return $on;
}

// Profilbild-Adresse: fertige Adressen/Pfade direkt, sonst Discord-Hash über die Standard-Funktion
function kr_avatar(string $id, ?string $avatar): string
{
    if ($avatar && (str_starts_with($avatar, '/') || str_starts_with($avatar, 'http'))) {
        return $avatar;
    }
    return getAvatarUrl(['id' => $id, 'avatar' => $avatar]);
}

// Name und Profilbild aus kr_profiles über die Sitzung legen (nach jeder Anmeldung)
function auth_apply_profile(array $user): array
{
    $st = db()->prepare('SELECT display_name, avatar FROM kr_profiles WHERE user_key = ?');
    $st->execute([(string)$user['id']]);
    $row = $st->fetch();
    if (!$row) return $user;

    $user['name'] = $row['display_name'];
    if (!empty($row['avatar'])) {
        $user['avatar'] = $row['avatar'];
    } elseif (!empty($user['avatar']) && !str_starts_with($user['avatar'], '/') && !str_starts_with($user['avatar'], 'http')) {
        // Alte lokale Bilder liegen als Dateiname im Upload-Ordner
        $user['avatar'] = '/uploads/' . $user['avatar'];
    }
    return $user;
}

// Alle Standardbilder aus img/avatars (preset-*.png/.jpg/.jpeg/.webp), als Web-Pfade
function avatar_presets(): array
{
    $files = glob(__DIR__ . '/img/avatars/preset-*.{png,jpg,jpeg,webp}', GLOB_BRACE) ?: [];
    sort($files, SORT_NATURAL);
    return array_map(fn($f) => '/img/avatars/' . basename($f), $files);
}

// ---------- Verknüpfung mehrerer Anmeldungen zu einem Profil ----------

// Anmelde-Schlüssel -> Hauptkonto (ist keine Verknüpfung da, bleibt es der Schlüssel selbst)
function canonical_key(string $loginKey): string
{
    $st = db()->prepare('SELECT profile_key FROM kr_links WHERE login_key = ?');
    $st->execute([$loginKey]);
    return (string)($st->fetchColumn() ?: $loginKey);
}

// Alle Anmeldungen, die zu diesem Profil gehören (inkl. Hauptkonto)
function linked_logins(string $profileKey): array
{
    $st = db()->prepare('SELECT login_key FROM kr_links WHERE profile_key = ? ORDER BY created_at');
    $st->execute([$profileKey]);
    return array_merge([$profileKey], $st->fetchAll(PDO::FETCH_COLUMN));
}

// Bild-Adresse einer verbundenen Anmeldung (nur wenn sie zum Profil gehört)
function linked_avatar_url(string $profileKey, string $loginKey): ?string
{
    if (!in_array($loginKey, linked_logins($profileKey), true)) return null;
    $st = db()->prepare('SELECT url FROM kr_provider_avatars WHERE login_key = ?');
    $st->execute([$loginKey]);
    $u = $st->fetchColumn();
    return $u ?: null;
}

// Bild einer Anmeldung speichern (bei jeder Anmeldung aktualisieren)
function auth_save_provider_avatar(string $loginKey, ?string $url): void
{
    if (!$url) return;
    db()->prepare('INSERT INTO kr_provider_avatars (login_key, url) VALUES (?, ?) ON DUPLICATE KEY UPDATE url = VALUES(url)')
        ->execute([$loginKey, $url]);
}

// Anmeldung an das aktuell angemeldete Profil hängen. Gibt eine Meldung zurück.
function auth_link_login(string $loginKey, ?string $avatarUrl): string
{
    $cur = (string)($_SESSION['discord_user']['id'] ?? '');
    if ($cur === '') return 'Bitte zuerst anmelden.';
    // Schon verbunden (oder das Hauptkonto selbst): nur das Bild aktualisieren
    if ($loginKey === $cur || in_array($loginKey, linked_logins($cur), true)) {
        auth_save_provider_avatar($loginKey, $avatarUrl);
        return 'Bild aktualisiert.';
    }
    if (canonical_key($loginKey) !== $loginKey) return 'Dieses Konto gehört schon zu einem anderen Profil.';
    $st = db()->prepare('SELECT 1 FROM kr_links WHERE login_key = ?');
    $st->execute([$loginKey]);
    if ($st->fetchColumn()) return 'Dieses Konto gehört schon zu einem anderen Profil.';
    db()->prepare('INSERT INTO kr_links (login_key, profile_key) VALUES (?, ?)')->execute([$loginKey, $cur]);
    auth_save_provider_avatar($loginKey, $avatarUrl);
    return 'Konto verbunden.';
}

// Alle Rollen-Abzeichen mit Anzeigename. Manuell vergeben (Admin-Seite): developer, supporter, bug_hunter, gruender.
// Automatisch: nur admin (in kr_admins). Alle anderen Rollen vergibt der Admin.
const KR_BADGE_LABELS = [
    'admin' => 'Admin',
    'developer' => 'Developer',
    'supporter' => 'Supporter',
    'bug_hunter' => 'Bug Hunter',
    'gruender' => 'Erste 100 Konten',
    'vip' => 'VIP',
    'premium' => 'Premium',
    'raetsel_meister' => 'Rätsel-Meister',
    'stammspieler' => 'Stammspieler',
    'raetsel_serie' => 'Rätsel-Serie',
    'scharfschuetze' => 'Scharfschütze',
    'punktejaeger' => 'Punktejäger',
    'testpilot' => 'Testpilot',
    'hilfsbereit' => 'Hilfsbereit',
    'designer' => 'Designer',
    'tester' => 'Tester',
    'github' => 'GitHub',
    'steam' => 'Steam',
    'twitch' => 'Twitch',
    'facebook' => 'Facebook',
    'tiktok' => 'TikTok',
    'spotify' => 'Spotify',
    'ki_pionier' => 'KI-Pionier',
    'ki_sammler' => 'KI-Sammler',
];
// Vom Admin vergeben. VIP und Bug Hunter gibt es nur auf diesem Weg.
const KR_BADGE_MANUAL = ['developer', 'supporter', 'bug_hunter', 'gruender', 'vip', 'premium', 'testpilot', 'hilfsbereit', 'designer', 'tester'];
// Vom System vergeben (Berechnung aus den Daten): admin, stammspieler, raetsel_meister.
const KR_BADGE_AUTO = ['admin', 'stammspieler', 'raetsel_meister', 'raetsel_serie', 'scharfschuetze', 'punktejaeger', 'ki_pionier', 'ki_sammler'];
const KR_STAMMSPIELER_RUNDEN = 20;
const KR_RAETSEL_SERIE_TAGE = 7;
const KR_SCHARFSCHUETZE_TREFFER = 10;
const KR_PUNKTEJAEGER_PUNKTE = 1000;

// Badges eines Profils (Liste wie ['discord', 'google', 'admin', ...])
function user_badges(string $key): array
{
    $st = db()->prepare('SELECT badge, is_teacher FROM kr_profiles WHERE user_key = ?');
    $st->execute([$key]);
    $row = $st->fetch() ?: [];
    $b = (string)($row['badge'] ?? '');
    $list = array_values(array_intersect(array_filter(explode(',', $b)), ['discord', 'google', 'vector', 'github', 'steam', 'twitch', 'facebook', 'tiktok', 'spotify', 'epic']));
    // Lehrer-Badge: nur vom Admin vergeben, nicht selbst wählbar
    if (!empty($row['is_teacher'])) array_unshift($list, 'teacher');
    // Rollen und automatische Abzeichen. Fehlen die Tabellen, bleibt die Liste unverändert.
    try {
        $rs = db()->prepare('SELECT role FROM kr_roles WHERE user_key = ?');
        $rs->execute([$key]);
        foreach ($rs->fetchAll(PDO::FETCH_COLUMN) as $role) {
            if (in_array($role, KR_BADGE_MANUAL, true) && !in_array($role, $list, true)) $list[] = $role;
        }
    } catch (Throwable $e) {
    }
    foreach (badge_auto_list($key) as $auto) {
        if (!in_array($auto, $list, true)) array_unshift($list, $auto);
    }
    // Erfolgs- und Event-Abzeichen (Adventskalender, Wochen-Herausforderungen usw.), die der Nutzer sichtbar hat
    foreach (badge_sichtbar_liste($key) as $code) {
        if (!in_array($code, $list, true)) $list[] = $code;
    }
    return $list;
}

// Anzeigename eines Abzeichens: erst feste Namen, dann Erfolgs-/Event-Abzeichen
function badge_name(string $code): string
{
    if (isset(KR_BADGE_LABELS[$code])) return KR_BADGE_LABELS[$code];
    if (defined('ADVENT_BADGES') && isset(ADVENT_BADGES[$code]['name'])) return ADVENT_BADGES[$code]['name'];
    return ucfirst($code);
}

// Legt die Tabellen für die Abzeichen-Anzeige an, falls sie fehlen.
// kr_badge_einstellung: auto_an = neue Abzeichen automatisch anzeigen (Standard 1)
// kr_badge_wahl: einzelne Entscheidungen (aktiv 1 = an, 0 = aus)
function badge_tabellen_bereit(): void
{
    static $fertig = false;
    if ($fertig) return;
    $fertig = true;
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS kr_badge_einstellung (user_key VARCHAR(64) NOT NULL PRIMARY KEY, auto_an TINYINT(1) NOT NULL DEFAULT 1) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        db()->exec("CREATE TABLE IF NOT EXISTS kr_badge_wahl (user_key VARCHAR(64) NOT NULL, badge_code VARCHAR(64) NOT NULL, aktiv TINYINT(1) NOT NULL, PRIMARY KEY (user_key, badge_code)) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $e) {
    }
}

// Erfolgs- und Event-Abzeichen, die auf dem Profil stehen: alle verdienten, außer die der Nutzer ausgeblendet hat
function badge_sichtbar_liste(string $key): array
{
    badge_tabellen_bereit();
    $out = [];
    try {
        $st = db()->prepare('SELECT badge_code FROM kr_user_badges WHERE user_key = ?');
        $st->execute([$key]);
        $verdient = $st->fetchAll(PDO::FETCH_COLUMN);
        if (!$verdient) return [];
        $a = db()->prepare('SELECT auto_an FROM kr_badge_einstellung WHERE user_key = ?');
        $a->execute([$key]);
        $autoFeld = $a->fetchColumn();
        $autoAn = ($autoFeld === false) ? true : (bool)$autoFeld;
        $w = db()->prepare('SELECT badge_code, aktiv FROM kr_badge_wahl WHERE user_key = ?');
        $w->execute([$key]);
        $wahl = [];
        foreach ($w->fetchAll() as $r) $wahl[$r['badge_code']] = (bool)$r['aktiv'];
        foreach ($verdient as $code) {
            $sichtbar = array_key_exists($code, $wahl) ? $wahl[$code] : $autoAn;
            if ($sichtbar) $out[] = $code;
        }
    } catch (Throwable $e) {
    }
    return $out;
}

// Automatisch berechnete Abzeichen eines Nutzers
function badge_auto_list(string $key): array
{
    $out = [];
    try {
        if (badge_is_admin($key)) $out[] = 'admin';
        // Premium: automatisch, solange die Premium-Tage laufen (durch Empfehlungen oder Adventskalender)
        $pst = db()->prepare('SELECT 1 FROM kr_premium WHERE user_key = ? AND premium_until > NOW()');
        $pst->execute([$key]);
        if ($pst->fetchColumn()) $out[] = 'premium';
        if (badge_is_stammspieler($key)) $out[] = 'stammspieler';
        if (badge_is_raetsel_meister($key)) $out[] = 'raetsel_meister';
        if (badge_is_raetsel_serie($key)) $out[] = 'raetsel_serie';
        if (badge_is_scharfschuetze($key)) $out[] = 'scharfschuetze';
        if (badge_is_punktejaeger($key)) $out[] = 'punktejaeger';
        if (badge_is_ki_pionier($key)) $out[] = 'ki_pionier';
        if (badge_is_ki_sammler($key)) $out[] = 'ki_sammler';
        // Creator- und OG-Badges (automatisch durch den Creator-Code)
        foreach (creator_badge_keys($key) as $ck) $out[] = $ck;
    } catch (Throwable $e) {
    }
    return $out;
}

// Stammspieler: mindestens KR_STAMMSPIELER_RUNDEN gespielte Runden in der Historie
function badge_is_stammspieler(string $key): bool
{
    $st = db()->prepare('SELECT COUNT(*) FROM kr_history WHERE results LIKE ?');
    $st->execute(['%"id":"' . addcslashes($key, '%_\\') . '"%']);
    return (int)$st->fetchColumn() >= KR_STAMMSPIELER_RUNDEN;
}

// Rätsel-Meister: war in mindestens einer abgeschlossenen Woche Platz 1 der Wochen-Rangliste
function badge_is_raetsel_meister(string $key): bool
{
    $sql = "
        SELECT 1 FROM (
            SELECT user_key, YEARWEEK(day, 1) AS wk, SUM(points) AS pts
            FROM kr_daily_answers
            WHERE YEARWEEK(day, 1) < YEARWEEK(CURDATE(), 1)
            GROUP BY user_key, wk
        ) t
        JOIN (
            SELECT wk, MAX(pts) AS mx FROM (
                SELECT user_key, YEARWEEK(day, 1) AS wk, SUM(points) AS pts
                FROM kr_daily_answers
                WHERE YEARWEEK(day, 1) < YEARWEEK(CURDATE(), 1)
                GROUP BY user_key, wk
            ) w GROUP BY wk
        ) m ON m.wk = t.wk AND m.mx = t.pts
        WHERE t.user_key = ? AND t.pts > 0
        LIMIT 1";
    $st = db()->prepare($sql);
    $st->execute([$key]);
    return (bool)$st->fetchColumn();
}

// Rätsel-Serie: das Tagesrätsel mindestens KR_RAETSEL_SERIE_TAGE Tage hintereinander beantwortet
function badge_is_raetsel_serie(string $key): bool
{
    $st = db()->prepare('SELECT DISTINCT day FROM kr_daily_answers WHERE user_key = ? ORDER BY day');
    $st->execute([$key]);
    $lauf = 0;
    $vorher = null;
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $tag) {
        $t = strtotime((string)$tag);
        $lauf = ($vorher !== null && $t - $vorher === 86400) ? $lauf + 1 : 1;
        $vorher = $t;
        if ($lauf >= KR_RAETSEL_SERIE_TAGE) return true;
    }
    return false;
}

// Scharfschütze: KR_SCHARFSCHUETZE_TREFFER richtige Tagesrätsel
function badge_is_scharfschuetze(string $key): bool
{
    $st = db()->prepare('SELECT COUNT(*) FROM kr_daily_answers WHERE user_key = ? AND correct = 1');
    $st->execute([$key]);
    return (int)$st->fetchColumn() >= KR_SCHARFSCHUETZE_TREFFER;
}

// Punktejäger: insgesamt KR_PUNKTEJAEGER_PUNKTE Punkte mit dem eigenen Team in der Historie
function badge_is_punktejaeger(string $key): bool
{
    $st = db()->prepare('SELECT results FROM kr_history WHERE results LIKE ?');
    $st->execute(['%"id":"' . addcslashes($key, '%_\\') . '"%']);
    $summe = 0;
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $json) {
        foreach ((array)json_decode((string)$json, true) as $team) {
            foreach ((array)($team['members'] ?? []) as $m) {
                if ((string)($m['id'] ?? '') === $key) {
                    $summe += (int)($team['points'] ?? 0);
                    break;
                }
            }
        }
        if ($summe >= KR_PUNKTEJAEGER_PUNKTE) return true;
    }
    return false;
}

// KI-Pionier: mindestens einen eigenen KI-Schlüssel hinterlegt
function badge_is_ki_pionier(string $key): bool
{
    $st = db()->prepare('SELECT COUNT(*) FROM kr_api_keys WHERE user_key = ?');
    $st->execute([$key]);
    return (int)$st->fetchColumn() >= 1;
}

// KI-Sammler: Schlüssel bei drei verschiedenen Anbietern hinterlegt
function badge_is_ki_sammler(string $key): bool
{
    $st = db()->prepare('SELECT COUNT(DISTINCT provider) FROM kr_api_keys WHERE user_key = ?');
    $st->execute([$key]);
    return (int)$st->fetchColumn() >= 3;
}

function badge_is_admin(string $key): bool
{
    $st = db()->prepare('SELECT 1 FROM kr_admins WHERE user_key = ?');
    $st->execute([$key]);
    return (bool)$st->fetchColumn();
}

// Gast über den Lehrer-Link (kein Konto, nur Name für die Runde)
function is_guest(): bool
{
    return !empty($_SESSION['discord_user']['guest']);
}

// Zweite Profilfarbe (Verlauf): Premium, Admin, Developer und VIP
function farben_perk(string $key): bool
{
    try {
        if (badge_is_admin($key)) return true;
        if (function_exists('coins_hat_artikel') && coins_hat_artikel($key, 'farbe2')) return true;
        $st = db()->prepare("SELECT 1 FROM kr_roles WHERE user_key = ? AND role IN ('developer', 'vip', 'premium')");
        $st->execute([$key]);
        if ($st->fetchColumn()) return true;
        $pst = db()->prepare('SELECT 1 FROM kr_premium WHERE user_key = ? AND premium_until > NOW()');
        $pst->execute([$key]);
        return (bool)$pst->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

// Anbieter eines Anmelde-Schlüssels (z. B. 'google_123' -> 'google'). Ohne Präfix: Discord.
const KR_ANBIETER_NAMEN = [
    'discord' => 'Discord',
    'google'  => 'Google',
    'vector'  => 'Vector',
    'github'  => 'GitHub',
    'steam'   => 'Steam',
    'twitch'  => 'Twitch',
    'facebook' => 'Facebook',
    'tiktok' => 'TikTok',
    'spotify' => 'Spotify',
    'epic' => 'Epic Games',
];
function login_anbieter(string $loginKey): string
{
    foreach (['local', 'google', 'vector', 'github', 'steam', 'twitch', 'facebook', 'tiktok', 'spotify', 'epic'] as $a) {
        if (str_starts_with($loginKey, $a . '_')) return $a;
    }
    return 'discord';
}

require_once __DIR__ . '/creator/creator_lib.php';

// Vom Admin hochgeladenes Bild eines Abzeichens, falls vorhanden (sonst null)
// Pfad mit Versionsnummer aus dem Dateiinhalt: "/css/x.css" wird zu "/css/x.css?v=3fa9c1d2".
// Ändert sich die Datei, ändert sich der Hash und der Browser lädt sie neu.
function asset_url(string $pfad): string
{
    $datei = __DIR__ . $pfad;
    $version = is_file($datei) ? substr(md5_file($datei), 0, 8) : '0';
    return $pfad . '?v=' . $version;
}

function badge_override_url(string $key): ?string
{
    if (!preg_match('/^[a-z0-9_]+$/', $key)) return null;
    foreach (['png', 'webp', 'jpg'] as $ext) {
        $datei = __DIR__ . '/uploads/badges/' . $key . '.' . $ext;
        if (is_file($datei)) {
            // ?v= mit Änderungszeit: ein neu hochgeladenes Bild wird nicht aus dem Cache gezeigt
            return asset_url('/uploads/badges/' . $key . '.' . $ext) . '?v=' . filemtime($datei);
        }
    }
    return null;
}

// Badge-Bilder als HTML (neben dem Namen)
function badge_imgs(array $badges): string
{
    $html = '';
    foreach ($badges as $b) {
        // Creator-Badges zeichnet der Creator selbst (Bild oder Vorlage)
        if (str_starts_with($b, 'creator:') || str_starts_with($b, 'creator_og:')) {
            $html .= creator_badge_html((int)substr($b, strpos($b, ':') + 1), str_starts_with($b, 'creator_og:'));
            continue;
        }
        $label = badge_name($b);
        // Vom Admin hochgeladenes Bild hat Vorrang vor dem Standardbild
        $src = badge_override_url($b);
        if ($src === null) {
            // Ohne Bilddatei zeigen Erfolgs-/Event-Abzeichen ihr Symbol
            if (!is_file(__DIR__ . '/img/badges/' . $b . '-badge.svg') && !is_file(__DIR__ . '/img/badges/' . $b . '-badge.png') && defined('ADVENT_BADGES') && isset(ADVENT_BADGES[$b]['icon'])) {
                $html .= '<span class="badge-icon badge-emoji" title="' . htmlspecialchars($label) . '">' . htmlspecialchars(ADVENT_BADGES[$b]['icon']) . '</span>';
                continue;
            }
            // Neue Abzeichen gibt es als SVG, die älteren als PNG
            $ext = is_file(__DIR__ . '/img/badges/' . $b . '-badge.svg') ? 'svg' : 'png';
            $datei = __DIR__ . '/img/badges/' . $b . '-badge.' . $ext;
            // ?v= mit Änderungszeit: nach einem neuen Bild lädt der Browser es sofort neu
            $src = asset_url('/img/badges/' . $b . '-badge.' . $ext) . (is_file($datei) ? '?v=' . filemtime($datei) : '');
        }
        $html .= '<img class="badge-icon" src="' . htmlspecialchars($src) . '" alt="' . htmlspecialchars($label) . '" title="' . htmlspecialchars($label) . '">';
    }
    return $html;
}
// Gesperrte Konten mit laufendem Löschantrag: Sitzung beenden und Hinweis zeigen
function loeschung_sperre_pruefen(): void
{
    $u = $_SESSION['discord_user'] ?? null;
    if (!$u) return;
    $script = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    if (in_array($script, ['einspruch.php', 'gesperrt.php'], true)) return;
    try {
        $st = db()->prepare("SELECT 1 FROM kr_deletion_requests WHERE user_key = ? AND status = 'pending' LIMIT 1");
        $st->execute([(string)$u['id']]);
        if ($st->fetchColumn()) {
            // Mit E-Mail: Sitzung beenden, der Einspruch läuft über den Mail-Link.
            // Ohne E-Mail: Sitzung bleibt, die Sperrseite bietet den Einspruch an.
            if (auth_email_for((string)$u['id']) === null) {
                header('Location: /loeschung/gesperrt.php');
                exit;
            }
            $_SESSION = [];
            session_destroy();
            header('Location: /loeschung/gesperrt.php');
            exit;
        }
    } catch (Throwable $e) {
        // Tabelle fehlt noch: Anmeldung bleibt möglich
    }
}
loeschung_sperre_pruefen();
altersgate_pruefen();

// Clickjacking-Schutz: Seiten dürfen nur von der eigenen Seite eingebettet werden (Profil-Vorschau)
if (!headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');
    header("Content-Security-Policy: frame-ancestors 'self'");
}

// Altersstufe: Konten brauchen eine Antwort (16 oder älter). Unter 16 nur mit Zustimmung eines Elternteils.
// Status in kr_altersstatus: 'ok', 'eltern_offen', 'gesperrt'. Kein Eintrag = noch nicht beantwortet.
function altersstatus_tabelle(): void
{
    static $fertig = false;
    if ($fertig) return;
    $fertig = true;
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS kr_altersstatus (user_key VARCHAR(64) NOT NULL PRIMARY KEY, status VARCHAR(20) NOT NULL, eltern_email VARCHAR(190) NULL, zustimm_hash CHAR(64) NULL, zustimm_ablauf DATETIME NULL, widerruf_hash CHAR(64) NULL, zugestimmt_am DATETIME NULL) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $e) {
    }
}

function altersstatus_von(string $key): ?string
{
    altersstatus_tabelle();
    try {
        $st = db()->prepare('SELECT status FROM kr_altersstatus WHERE user_key = ?');
        $st->execute([$key]);
        $v = $st->fetchColumn();
        return $v === false ? null : (string)$v;
    } catch (Throwable $e) {
        return 'ok'; // Tabelle nicht erreichbar: Anmeldung bleibt möglich
    }
}

function altersgate_pruefen(): void
{
    $u = $_SESSION['discord_user'] ?? null;
    if (!$u || !empty($u['test']) || is_guest()) return;
    $script = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    if (in_array($script, ['alter.php', 'alter_bestaetigen.php', 'logout.php', 'abmelden.php', 'impressum.php', 'datenschutz.php', 'terms.php', 'gesperrt.php'], true)) return;
    if (altersstatus_von((string)$u['id']) !== 'ok') {
        header('Location: /alter.php');
        exit;
    }
}
// Version 1.24
