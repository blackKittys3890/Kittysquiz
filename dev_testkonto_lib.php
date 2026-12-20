<?php
// Version 1.0
// Entwickler-Testkonten: Entwickler (Badge "developer") legen bis zu 3 Testkonten an und wechseln zwischen ihnen.
// Testkonten haben die E-Mail des Entwicklers mit Zusatz (name+testN@domain), einen Zufallsnamen und ein Standardbild.
// Sie tauchen nicht in Ranglisten auf (Schlüssel beginnt mit "test_").
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

const TESTKONTO_MAX = 3;
const TESTKONTO_PREFIX = 'test_';

function testkonto_tabelle(): void
{
    static $fertig = false;
    if ($fertig) return;
    $fertig = true;
    db()->exec("CREATE TABLE IF NOT EXISTS kr_test_konten (
        test_key VARCHAR(64) NOT NULL PRIMARY KEY,
        owner_key VARCHAR(64) NOT NULL,
        erstellt DATETIME NOT NULL,
        KEY idx_owner (owner_key)
    ) DEFAULT CHARSET=utf8mb4");
}

// Ist es ein Testkonto (Kennung beginnt mit test_)?
function testkonto_ist(string $key): bool
{
    return str_starts_with($key, TESTKONTO_PREFIX);
}

// Darf dieser Nutzer Testkonten haben? Nur mit Developer-Badge.
function testkonto_erlaubt(string $ownerKey): bool
{
    return !testkonto_ist($ownerKey) && in_array('developer', user_badges($ownerKey), true);
}

// Testkonten eines Entwicklers
function testkonto_liste(string $ownerKey): array
{
    testkonto_tabelle();
    $st = db()->prepare('SELECT t.test_key, p.display_name, p.avatar FROM kr_test_konten t
                         LEFT JOIN kr_profiles p ON p.user_key = t.test_key
                         WHERE t.owner_key = ? ORDER BY t.erstellt');
    $st->execute([$ownerKey]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

// Zufallsname aus Adjektiv und Tier, z. B. "Flinke Eule 42"
function testkonto_zufallsname(): string
{
    $adjektive = ['Flinke', 'Fröhliche', 'Mutige', 'Stille', 'Wilde', 'Kluge', 'Sonnige', 'Schnelle', 'Freche', 'Ruhige'];
    $tiere = ['Katze', 'Fuchs', 'Eule', 'Otter', 'Hase', 'Igel', 'Dachs', 'Luchs', 'Biber', 'Robbe'];
    return $adjektive[random_int(0, count($adjektive) - 1)] . ' ' . $tiere[random_int(0, count($tiere) - 1)] . ' ' . random_int(10, 99);
}

// Testkonto anlegen. Gibt [true, Meldung] oder [false, Fehler] zurück.
function testkonto_anlegen(string $ownerKey): array
{
    testkonto_tabelle();
    if (!testkonto_erlaubt($ownerKey)) return [false, 'Nur Entwickler können Testkonten anlegen.'];
    if (count(testkonto_liste($ownerKey)) >= TESTKONTO_MAX) return [false, 'Du hast schon ' . TESTKONTO_MAX . ' Testkonten.'];

    $mail = auth_email_for($ownerKey);
    if ($mail === null || !filter_var($mail, FILTER_VALIDATE_EMAIL)) {
        return [false, 'Hinterlege zuerst deine E-Mail-Adresse im Profil.'];
    }
    [$local, $domain] = explode('@', strtolower($mail), 2);

    // Freie E-Mail-Variante suchen: name+test1@domain, name+test2@domain, ...
    $testMail = null;
    for ($n = 1; $n <= 50; $n++) {
        $kandidat = $local . '+test' . $n . '@' . $domain;
        $c = db()->prepare('SELECT 1 FROM kr_emails WHERE email = ?');
        $c->execute([$kandidat]);
        if (!$c->fetchColumn()) { $testMail = $kandidat; break; }
    }
    if ($testMail === null) return [false, 'Keine freie E-Mail-Variante gefunden.'];

    $key = TESTKONTO_PREFIX . bin2hex(random_bytes(8));
    $name = testkonto_zufallsname();
    $handle = 'test' . random_int(100000, 999999);
    for ($i = 0; $i < 50; $i++) {
        $c = db()->prepare('SELECT 1 FROM kr_profiles WHERE handle = ?');
        $c->execute([$handle]);
        if (!$c->fetchColumn()) break;
        $handle = 'test' . random_int(100000, 999999);
    }
    $avatar = '/img/avatars/preset-' . random_int(1, 7) . '.jpg';

    db()->prepare('INSERT INTO kr_profiles (user_key, display_name, handle, avatar) VALUES (?, ?, ?, ?)')
        ->execute([$key, $name, $handle, $avatar]);
    db()->prepare('INSERT INTO kr_emails (user_key, email) VALUES (?, ?)')->execute([$key, $testMail]);
    db()->prepare('INSERT INTO kr_test_konten (test_key, owner_key, erstellt) VALUES (?, ?, NOW())')
        ->execute([$key, $ownerKey]);

    return [true, 'Testkonto „' . $name . '“ angelegt.'];
}

// Zu einem Testkonto wechseln. Das ursprüngliche Konto wird in der Sitzung gemerkt.
function testkonto_wechseln(string $ownerKey, string $testKey): array
{
    testkonto_tabelle();
    $st = db()->prepare('SELECT 1 FROM kr_test_konten WHERE test_key = ? AND owner_key = ?');
    $st->execute([$testKey, $ownerKey]);
    if (!$st->fetchColumn()) return [false, 'Dieses Testkonto gehört nicht zu dir.'];

    $p = db()->prepare('SELECT display_name FROM kr_profiles WHERE user_key = ?');
    $p->execute([$testKey]);
    $name = (string)($p->fetchColumn() ?: 'Testkonto');

    if (!isset($_SESSION['test_origin'])) {
        $_SESSION['test_origin'] = $_SESSION['discord_user'];
    }
    $_SESSION['discord_user'] = auth_apply_profile([
        'id'         => $testKey,
        'name'       => $name,
        'username'   => $name,
        'avatar'     => null,
        'premium'    => 0,
        'decoration' => null,
    ]);
    return [true, 'Du bist jetzt im Testkonto „' . $name . '“.'];
}

// Zurück zum eigenen Konto
function testkonto_zurueck(): void
{
    if (isset($_SESSION['test_origin'])) {
        $_SESSION['discord_user'] = $_SESSION['test_origin'];
        unset($_SESSION['test_origin']);
    }
}
