<?php
// Version 1.2
// Creator-Badges: Codes einlösen, Unterstützung verwalten, Badge zeichnen.
// Regeln: Ein Nutzer unterstützt nur einen aktiven Creator. Wird der Status entzogen, bleibt das OG-Badge.

const KR_CREATOR_VORLAGEN = [
    'stern' => '★',
    'krone' => '♛',
    'blitz' => '⚡',
    'herz'  => '♥',
    'raute' => '◆',
];

function creator_by_code(string $code): ?array
{
    $st = db()->prepare('SELECT * FROM kr_creators WHERE code = ? AND aktiv = 1');
    $st->execute([strtoupper(trim($code))]);
    return $st->fetch() ?: null;
}

function creator_by_user(string $userKey): ?array
{
    $st = db()->prepare('SELECT * FROM kr_creators WHERE user_key = ?');
    $st->execute([$userKey]);
    return $st->fetch() ?: null;
}

// Gibt null bei Erfolg zurück, sonst den Fehlerschlüssel (ohne Präfix "creator.")
function creator_code_einloesen(string $userKey, string $code): ?string
{
    $neu = creator_by_code($code);
    if (!$neu) return 'code_ungueltig';

    $st = db()->prepare('SELECT creator_id FROM kr_creator_support WHERE user_key = ?');
    $st->execute([$userKey]);
    $cur = $st->fetchColumn();

    if ($cur !== false) {
        if ((int)$cur === (int)$neu['id']) return 'schon_unterstuetzt';
        $aktiv = db()->prepare('SELECT aktiv FROM kr_creators WHERE id = ?');
        $aktiv->execute([(int)$cur]);
        if ((int)$aktiv->fetchColumn() === 1) return 'schon_anderer';
        // Alter Creator ist nicht mehr aktiv: sein OG-Badge bleibt erhalten
        db()->prepare('INSERT IGNORE INTO kr_creator_og (user_key, creator_id) VALUES (?, ?)')
            ->execute([$userKey, (int)$cur]);
    }
    db()->prepare('REPLACE INTO kr_creator_support (user_key, creator_id) VALUES (?, ?)')
        ->execute([$userKey, (int)$neu['id']]);
    return null;
}

// Automatische Creator-Badges eines Nutzers: 'creator:ID' (aktiv) und 'creator_og:ID' (OG)
function creator_badge_keys(string $userKey): array
{
    $out = [];
    $st = db()->prepare('SELECT s.creator_id, c.aktiv FROM kr_creator_support s
        JOIN kr_creators c ON c.id = s.creator_id WHERE s.user_key = ?');
    $st->execute([$userKey]);
    foreach ($st->fetchAll() as $r) {
        $out[] = ((int)$r['aktiv'] === 1 ? 'creator:' : 'creator_og:') . (int)$r['creator_id'];
    }
    $og = db()->prepare('SELECT creator_id FROM kr_creator_og WHERE user_key = ?');
    $og->execute([$userKey]);
    foreach ($og->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $out[] = 'creator_og:' . (int)$id;
    }
    return array_values(array_unique($out));
}

// Badge-HTML eines Creators: eigenes Bild oder Vorlage (Symbol, Farbe, Text)
function creator_badge_html(int $id, bool $og): string
{
    $st = db()->prepare('SELECT name, badge_mode, badge_color, badge_text, badge_vorlage, badge_bild FROM kr_creators WHERE id = ?');
    $st->execute([$id]);
    $c = $st->fetch();
    if (!$c) return '';

    $titel = htmlspecialchars((string)$c['name'] . ($og ? ' (OG)' : ' (Creator)'));
    $klasse = 'badge-icon creator-badge' . ($og ? ' creator-og' : '');

    if ($c['badge_mode'] === 'bild' && !empty($c['badge_bild'])) {
        return '<img class="' . $klasse . '" src="/img/creator/' . htmlspecialchars((string)$c['badge_bild']) . '" alt="' . $titel . '" title="' . $titel . '" style="width:28px;height:28px;object-fit:contain;vertical-align:middle;">';
    }

    $symbol = KR_CREATOR_VORLAGEN[$c['badge_vorlage']] ?? '★';
    $farbe = preg_match('/^#[0-9a-fA-F]{6}$/', (string)$c['badge_color']) ? $c['badge_color'] : '#f5a623';
    $rahmen = $og ? 'outline:2px dashed #ffffff;' : '';
    $html = '<span class="' . $klasse . '" title="' . $titel . '" style="display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;border-radius:50%;background:' . $farbe . ';color:#fff;font-size:14px;font-weight:bold;vertical-align:middle;' . $rahmen . '">' . htmlspecialchars($symbol) . '</span>';
    $text = mb_substr((string)$c['badge_text'], 0, 4, 'UTF-8');
    if ($text !== '') {
        $html .= ' <span style="font-size:12px;font-weight:bold;color:' . $farbe . ';vertical-align:middle;">' . htmlspecialchars($text) . '</span>';
    }
    return $html;
}

// Speichert die Gestaltung. Gibt null bei Erfolg zurück, sonst einen Fehlerschlüssel.
function creator_design_speichern(int $id, array $post, ?array $datei): ?string
{
    $st = db()->prepare('SELECT * FROM kr_creators WHERE id = ?');
    $st->execute([$id]);
    $alt = $st->fetch();
    if (!$alt) return 'nur_creator';

    $name = mb_substr(trim((string)($post['name'] ?? '')), 0, 60, 'UTF-8');
    if ($name === '') $name = (string)$alt['name'];

    $modus = ($post['badge_mode'] ?? '') === 'bild' ? 'bild' : 'vorlage';
    $farbe = (string)($post['badge_color'] ?? '');
    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $farbe)) $farbe = (string)$alt['badge_color'];
    $vorlage = (string)($post['badge_vorlage'] ?? '');
    if (!isset(KR_CREATOR_VORLAGEN[$vorlage])) $vorlage = (string)$alt['badge_vorlage'];
    $text = mb_substr(trim((string)($post['badge_text'] ?? '')), 0, 4, 'UTF-8');

    $bild = $alt['badge_bild'];
    if ($datei && ($datei['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
        if (($datei['size'] ?? 0) > 300 * 1024) return 'bild_fehler';
        $info = @getimagesize((string)$datei['tmp_name']);
        $typen = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'];
        if (!$info || !isset($typen[$info[2]]) || $info[0] > 512 || $info[1] > 512) return 'bild_fehler';
        $ordner = dirname(__DIR__) . '/img/creator';
        if (!is_dir($ordner)) mkdir($ordner, 0755, true);
        $datei_name = $id . '.' . $typen[$info[2]];
        if (!move_uploaded_file((string)$datei['tmp_name'], $ordner . '/' . $datei_name)) return 'bild_fehler';
        $bild = $datei_name;
    }
    if ($modus === 'bild' && empty($bild)) $modus = 'vorlage';

    db()->prepare('UPDATE kr_creators SET name = ?, badge_mode = ?, badge_color = ?, badge_text = ?, badge_vorlage = ?, badge_bild = ? WHERE id = ?')
        ->execute([$name, $modus, $farbe, $text, $vorlage, $bild, $id]);
    return null;
}
// Version 1.0

// Creator-Links: pro Plattform eine https-URL auf die passende Domain
const KR_CREATOR_PLATTFORMEN = [
    'youtube'   => ['youtube.com', 'youtu.be'],
    'twitch'    => ['twitch.tv'],
    'tiktok'    => ['tiktok.com'],
    'instagram' => ['instagram.com'],
];

function creator_links_laden(int $id): array
{
    $st = db()->prepare('SELECT plattform, url FROM kr_creator_links WHERE creator_id = ?');
    $st->execute([$id]);
    $out = [];
    foreach ($st->fetchAll() as $z) $out[$z['plattform']] = $z['url'];
    return $out;
}

function creator_link_gueltig(string $url, array $domains): bool
{
    $teile = parse_url($url);
    if (!$teile || ($teile['scheme'] ?? '') !== 'https' || empty($teile['host'])) return false;
    $host = strtolower($teile['host']);
    foreach ($domains as $d) {
        if ($host === $d || str_ends_with($host, '.' . $d)) return true;
    }
    return false;
}

// Gibt null bei Erfolg zurück, sonst 'link_ungueltig'. Leeres Feld entfernt den Link.
function creator_links_speichern(int $id, array $post): ?string
{
    $links = is_array($post['links'] ?? null) ? $post['links'] : [];
    $db = db();
    $db->beginTransaction();
    try {
        foreach (KR_CREATOR_PLATTFORMEN as $plattform => $domains) {
            $url = trim((string)($links[$plattform] ?? ''));
            if ($url === '') {
                $del = $db->prepare('DELETE FROM kr_creator_links WHERE creator_id = ? AND plattform = ?');
                $del->execute([$id, $plattform]);
                continue;
            }
            if (mb_strlen($url, 'UTF-8') > 255 || !creator_link_gueltig($url, $domains)) {
                $db->rollBack();
                return 'link_ungueltig';
            }
            $st = $db->prepare('INSERT INTO kr_creator_links (creator_id, plattform, url) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE url = VALUES(url)');
            $st->execute([$id, $plattform, $url]);
        }
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        return 'speichern_fehler';
    }
    return null;
}

// Creator-Profil: Beschreibung auf Deutsch und Englisch, Content-Sprache
const KR_CREATOR_CONTENT_SPRACHEN = [   
    'Content auf Deutsch' => 'Deutsch',
    'Content auf Englisch' => 'Englisch',
    'Content in beiden Sprachen / Content in both languages' => 'Deutsch und Englisch',
];

// Gibt null bei Erfolg zurück, sonst den Fehlerschlüssel 'profil_ungueltig'
function creator_profil_speichern(int $id, array $post): ?string
{
    $de = mb_substr(trim(strip_tags((string)($post['beschreibung_de'] ?? ''))), 0, 300, 'UTF-8');
    $en = mb_substr(trim(strip_tags((string)($post['beschreibung_en'] ?? ''))), 0, 300, 'UTF-8');
    $sprache = (string)($post['content_sprache'] ?? '');
    if (!array_key_exists($sprache, KR_CREATOR_CONTENT_SPRACHEN)) return 'profil_ungueltig';
    try {
        db()->prepare('UPDATE kr_creators SET beschreibung_de = ?, beschreibung_en = ?, content_sprache = ? WHERE id = ?')
            ->execute([$de !== '' ? $de : null, $en !== '' ? $en : null, $sprache, $id]);
    } catch (Throwable $e) {
        return 'profil_ungueltig';
    }
    return null;
}
