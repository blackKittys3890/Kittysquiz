<?php
// Version 2.3
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) {
    header('Location: /index.php');
    exit;
}
$me = $user['id'];
// Modi: welcher Spielmodus die Kategorie nutzt
const MODI_AUSWAHL = ['quiz' => 'Quiz-Duell', 'punkte' => 'Punkte-Spielfeld', 'higher_lower' => 'Höher oder tiefer', 'aktivitaet' => 'Activity-Modus', 'eingestuhlt' => 'Eingeschult', 'last_man_standing' => 'Last Man Standing'];
// Kurzer Hinweis je Modus, damit klar ist, welche Felder er braucht
const MODUS_HINWEIS = [
    'quiz' => 'Quiz-Duell: Frage mit Punktwert und Antwort. Spotify-Link ist optional.',
    'punkte' => 'Punkte-Spielfeld: Frage mit Punktwert und Antwort, wie im Quiz.',
    'higher_lower' => 'Höher oder tiefer: Name des Motivs und die Herzen als Zahl (1 bis 1000). Die Punkte sind fest.',
    'aktivitaet' => 'Activity-Modus: Begriff und Antwort eintragen. Die Tabu-Wörter darf man beim Beschreiben nicht nennen.',
    'eingestuhlt' => 'Eingeschult: Kategorie heißt „Kl. 5 · Mathe“ (Klasse 1 bis 13). Schwierigkeit 100, 200 oder 300.',
    'last_man_standing' => 'Last Man Standing: Jeder Eintrag ist ein Begriff. Lade für eine Bildanzeige ein Bild hoch; alternative Schreibweisen kannst du kommasepariert eintragen.',
];
// Fragepaket-Tags (feste Auswahl)
const PAKET_TAGS = ['schwer' => 'Schwer', 'schnellrunde' => 'Schnellrunde', 'mathe' => 'Mathe', 'fussball' => 'Fußball'];
$allowedPoints = [100, 200, 300, 400, 500, 600, 1000];
// Modus-Seite: ?modus=quiz|punkte|higher_lower|aktivitaet zeigt nur diese Kategorien
$filterModus = (string)($_GET['modus'] ?? '');
if (!isset(MODI_AUSWAHL[$filterModus])) $filterModus = '';

// Vorschau für Bild, Audio oder Video
function mediaThumb(string $url): string
{
    $e = strtolower(pathinfo($url, PATHINFO_EXTENSION));
    $u = htmlspecialchars($url);
    if (in_array($e, ['mp4', 'webm'], true)) return '<video src="' . $u . '" class="thumb" muted></video>';
    if (in_array($e, ['mp3', 'wav', 'ogg', 'm4a'], true)) return '<audio src="' . $u . '" controls></audio>';
    return '<img src="' . $u . '" class="thumb">';
}

function flash(string $text): void
{
    $_SESSION['flash'] = $text;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $catId  = (int)($_POST['cat'] ?? 0);

    if ($action === 'add_category') {
        $name = trim($_POST['name'] ?? '');
        $modus = (string)($_POST['modus'] ?? 'quiz');
        if (!isset(kr_modi_fuer_kategorien(MODI_AUSWAHL)[$modus])) $modus = 'quiz';
        if ($name === '' || mb_strlen($name) > 100) {
            flash('Kategoriename: 1 bis 100 Zeichen.');
        } elseif ($modus === 'eingestuhlt' && !preg_match('/^Kl\. ([1-9]|1[0-3]) · .+$/u', $name)) {
            flash('Eingeschult-Kategorien heißen so: Kl. 5 · Mathe (Klasse 1 bis 13).');
        } else {
            db()->prepare('INSERT INTO kr_categories (owner_id, name, modus) VALUES (?, ?, ?)')
                ->execute([$me, $name, $modus]);
            flash('Kategorie gespeichert.');
        }
    }
    elseif ($action === 'edit_category') {
        $name = trim($_POST['name'] ?? '');
        if ($name === '' || mb_strlen($name) > 100) {
            flash('Kategoriename: 1 bis 100 Zeichen.');
        } else {
            db()->prepare('UPDATE kr_categories SET name = ? WHERE id = ? AND owner_id = ?')
                ->execute([$name, $catId, $me]);
            flash('Kategorie umbenannt.');
        }
    }
    elseif ($action === 'delete_category') {
        db()->prepare('DELETE FROM kr_categories WHERE id = ? AND owner_id = ?')
            ->execute([(int)($_POST['id'] ?? 0), $me]);
        flash('Kategorie gelöscht.');
        $catId = 0;
    }
    elseif ($action === 'add_question' || $action === 'edit_question') {
        $qid      = (int)($_POST['qid'] ?? 0);
        $points   = (int)($_POST['points'] ?? 0);
        $question = trim($_POST['question'] ?? '');
        $answer   = trim($_POST['answer'] ?? '');
        $spotify  = trim($_POST['spotify_url'] ?? '');
        $spotifyUrl = $spotify !== '' ? $spotify : null;
        // Tabu-Wörter für den Activity-Modus: kommagetrennt, max. 10, je 30 Zeichen
        $tabuListe = array_values(array_filter(array_map(fn($t) => mb_substr(trim($t), 0, 30), explode(',', (string)($_POST['tabu'] ?? ''))), fn($t) => $t !== ''));
        $tabu = $tabuListe ? implode(',', array_slice($tabuListe, 0, 10)) : null;

        $stmt = db()->prepare('SELECT owner_id, modus FROM kr_categories WHERE id = ?');
        $stmt->execute([$catId]);
        $katZeile = $stmt->fetch();
        $owner = $katZeile['owner_id'] ?? false;
        $katModus = $katZeile['modus'] ?? 'quiz';
        // Höher oder tiefer: Name = Frage, Herzen = Antwort (Zahl), Punkte fest
        if (in_array($katModus, ['higher_lower', 'last_man_standing'], true)) {
            $points = 100;
        }

        if ($owner !== $me) {
            flash('Du kannst nur Kategorien bearbeiten, die du selbst angelegt hast.');
        } elseif ($spotify !== '' && !preg_match('#^https://open\.spotify\.com/(intl-[a-z]+/)?(track|album|playlist)/[A-Za-z0-9]+#', $spotify)) {
            flash('Der Spotify-Link ist ungültig. Bitte in Spotify „Link kopieren“ wählen und hier einfügen.');
        } elseif ($katModus === 'higher_lower' && (!ctype_digit($answer) || (int)$answer < 1 || (int)$answer > 1000)) {
            flash('Bitte die Herzen als Zahl zwischen 1 und 1000 eingeben.');
        } elseif ($katModus === 'eingestuhlt' && !in_array($points, [100, 200, 300], true)) {
            flash('Eingeschult: Schwierigkeit 100, 200 oder 300.');
        } elseif (!in_array($points, $allowedPoints, true) || $question === '' || $katModus !== 'last_man_standing' && $answer === '') {
            flash('Bitte Punktwert, Frage und Antwort ausfüllen.');
        } else {
            $imageUrl = null;
            
            // Bild-Upload verarbeiten
            if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
                $imageExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                $allowedExtensions = $katModus === 'last_man_standing'
                    ? $imageExtensions
                    : array_merge($imageExtensions, ['mp3', 'wav', 'ogg', 'm4a', 'mp4', 'webm']);
                if (in_array($ext, $allowedExtensions, true)) {
                    $uploadDir = dirname(__DIR__, 2) . '/uploads';
                    if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
                    $filename = 'q_' . uniqid() . '.' . $ext;
                    if (move_uploaded_file($_FILES['image']['tmp_name'], $uploadDir . '/' . $filename)) {
                        $imageUrl = '/uploads/' . $filename;
                    }
                }
            }
            
            // Wenn beim Bearbeiten kein neues Bild kam, das alte behalten
            if ($action === 'edit_question' && !$imageUrl) {
                $stmt = db()->prepare('SELECT image_url FROM kr_questions WHERE id = ?');
                $stmt->execute([$qid]);
                $imageUrl = $stmt->fetchColumn() ?: null;
            }

            if ($action === 'add_question') {
                db()->prepare('INSERT INTO kr_questions (category_id, points, question, answer, image_url, spotify_url, tabu) VALUES (?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$catId, $points, $question, $answer, $imageUrl, $spotifyUrl, $tabu]);
                flash('Frage gespeichert.');
            } else {
                db()->prepare('UPDATE kr_questions SET points = ?, question = ?, answer = ?, image_url = ?, spotify_url = ?, tabu = ? WHERE id = ?')
                    ->execute([$points, $question, $answer, $imageUrl, $spotifyUrl, $tabu, $qid]);
                flash('Frage aktualisiert.');
            }
        }
    }
    elseif ($action === 'toggle_share') {
        db()->prepare('UPDATE kr_categories SET geteilt = 1 - geteilt WHERE id = ? AND owner_id = ?')->execute([$catId, $me]);
        flash('Freigabe geändert.');
    }
    elseif ($action === 'set_tags') {
        // Nur bekannte Tags, durch Komma getrennt
        $gewaehlt = array_values(array_intersect(array_keys(PAKET_TAGS), (array)($_POST['tags'] ?? [])));
        db()->prepare('UPDATE kr_categories SET tags = ? WHERE id = ? AND owner_id = ?')
            ->execute([$gewaehlt ? implode(',', $gewaehlt) : null, $catId, $me]);
        flash('Tags gespeichert.');
    }
    elseif ($action === 'gut') {
        // „Funktioniert gut“: jeder Nutzer einmal, nur bei geteilten Paketen oder eigenen
        $ok = db()->prepare('SELECT 1 FROM kr_categories WHERE id = ? AND (owner_id = ? OR geteilt = 1)');
        $ok->execute([$catId, $me]);
        if ($ok->fetchColumn()) {
            $del = db()->prepare('DELETE FROM kr_pack_feedback WHERE category_id = ? AND user_key = ?');
            $del->execute([$catId, $me]);
            if ($del->rowCount() === 0) {
                db()->prepare('INSERT IGNORE INTO kr_pack_feedback (category_id, user_key) VALUES (?, ?)')->execute([$catId, $me]);
            }
        }
    }
    elseif ($action === 'copy_category') {
        $src = (int)($_POST['id'] ?? 0);
        $stmt = db()->prepare('SELECT name, modus FROM kr_categories WHERE id = ? AND (owner_id = ? OR geteilt = 1)');
        $stmt->execute([$src, $me]);
        $srcRow = $stmt->fetch();
        if ($srcRow === false) {
            flash('Kategorie nicht gefunden.');
        } else {
            db()->prepare('INSERT INTO kr_categories (owner_id, name, modus) VALUES (?, ?, ?)')
                ->execute([$me, mb_substr($srcRow['name'] . ' (Kopie)', 0, 100), $srcRow['modus'] ?? 'quiz']);
            $newId = (int)db()->lastInsertId();
            db()->prepare('INSERT INTO kr_questions (category_id, points, question, answer, image_url, spotify_url) SELECT ?, points, question, answer, image_url, spotify_url FROM kr_questions WHERE category_id = ?')
                ->execute([$newId, $src]);
            flash('Kategorie kopiert. Du kannst sie jetzt bearbeiten.');
            $catId = $newId;
        }
    }
    elseif ($action === 'delete_question') {
        db()->prepare('
            DELETE q FROM kr_questions q
            JOIN kr_categories c ON c.id = q.category_id
            WHERE q.id = ? AND c.owner_id = ?
        ')->execute([(int)($_POST['id'] ?? 0), $me]);
        flash('Frage gelöscht.');
    }

    $qs = [];
    if ($catId) $qs['cat'] = $catId;
    $f = (string)($_POST['filter'] ?? '');
    if (isset(MODI_AUSWAHL[$f])) $qs['modus'] = $f;
    header('Location: fragen.php' . ($qs ? '?' . http_build_query($qs) : ''));
    exit;
}

$msg = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);

// Eigene Kategorien und die anderer Nutzer, die sie geteilt haben
$stmt = db()->prepare('
    SELECT c.id, c.name, c.owner_id, c.geteilt, c.tags, c.modus, COUNT(DISTINCT q.id) AS qcount,
           (SELECT COUNT(*) FROM kr_pack_feedback f WHERE f.category_id = c.id) AS gut,
           (SELECT COUNT(*) FROM kr_pack_feedback f WHERE f.category_id = c.id AND f.user_key = ?) AS mein_gut
    FROM kr_categories c
    LEFT JOIN kr_questions q ON q.category_id = c.id
    WHERE c.owner_id = ? OR c.geteilt = 1
    GROUP BY c.id, c.name, c.owner_id, c.geteilt, c.tags, c.modus
    ORDER BY c.name
');
$stmt->execute([$me, $me]);
$categories = $stmt->fetchAll();

$selected = null;
$questions = [];
$editQ = null;

if (!empty($_GET['cat'])) {
    $stmt = db()->prepare('SELECT id, name, owner_id, geteilt, tags, modus FROM kr_categories WHERE id = ? AND (owner_id = ? OR geteilt = 1)');
    $stmt->execute([(int)$_GET['cat'], $me]);
    $selected = $stmt->fetch();
    if ($selected) {
        $stmt = db()->prepare('SELECT * FROM kr_questions WHERE category_id = ? ORDER BY points, id');
        $stmt->execute([$selected['id']]);
        $questions = $stmt->fetchAll();
    }
}

if (!empty($_GET['edit_q'])) {
    $stmt = db()->prepare('SELECT * FROM kr_questions WHERE id = ?');
    $stmt->execute([(int)$_GET['edit_q']]);
    $editQ = $stmt->fetch();
}

$isOwner = $selected && $selected['owner_id'] === $me;
$katModusF = $selected['modus'] ?? 'quiz';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kategorien & Fragen – <?= htmlspecialchars(defined('APP_NAME') ? APP_NAME : 'KittysQuiz') ?></title>
    <style>
        body { font-family: system-ui, sans-serif; background: #1f1438; color: #f5f0ff; margin: 0; padding: 30px; }
        a { color: #7fe7d9; text-decoration: none; }
        a:hover { text-decoration: underline; }
        h1, h2 { margin-top: 10px; }
        .panel { background: rgba(255,255,255,.06); border-radius: 14px; padding: 20px; margin-bottom: 24px; }
        input, textarea, select { padding: 10px; border-radius: 8px; border: none; font: inherit; box-sizing: border-box; background: #3b2a6b; color: #fff; }
        input[type=text], input[type=file], textarea, select { width: 100%; margin-top: 6px; }
        textarea { min-height: 70px; }
        label { display: block; margin-top: 12px; font-size: 14px; }
        button { padding: 10px 16px; border: none; border-radius: 8px; background: #3ddbc4; color: #1f1438; font-weight: bold; cursor: pointer; margin-top: 12px; }
        button.danger { background: #ff3b5c; color: #fff; }
        button.grey { background: #444; color: #fff; }
        button.small { padding: 6px 10px; font-size: 13px; margin: 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        td, th { text-align: left; padding: 8px; border-bottom: 1px solid rgba(255,255,255,.1); vertical-align: top; }
        .msg { color: #7fe7d9; font-weight: bold; }
        .muted { opacity: .6; font-size: 13px; }
        .inline { display: inline; }
        .thumb { max-width: 80px; max-height: 80px; border-radius: 8px; display: block; margin-top: 5px; }
        .actions { display: flex; gap: 6px; }
        .ki-btn { display: inline-block; padding: 10px 16px; border-radius: 8px; background: #ff6fb5; color: #fff; font-weight: bold; text-decoration: none; margin-top: 8px; }
        .ki-btn:hover { text-decoration: none; filter: brightness(1.1); }
        #katSearch { margin-top: 8px; }
        .small-tab { display: inline-block; padding: 6px 12px; margin: 0 6px 6px 0; border-radius: 999px; background: #3b2a6b; color: #fff; }
        .small-tab.on { background: #3ddbc4; color: #1f1438; font-weight: bold; text-decoration: none; }
    </style>
</head>
<body>
    <p><a class="btn btn-ghost btn-small" href="/lobby.php">← Zur Lobby</a></p>
    <h1>Kategorien & Fragen</h1>

    <?php if ($msg): ?><p class="msg"><?= htmlspecialchars($msg) ?></p><?php endif; ?>

    <div class="panel">
        <h2>Neue Kategorie</h2>
        <form method="post">
            <input type="hidden" name="action" value="add_category">
            <input type="hidden" name="filter" value="<?= htmlspecialchars($filterModus) ?>">
            <label>Name
                <input type="text" name="name" maxlength="100" required>
            </label>
            <label>Modus
                <select name="modus">
                    <?php foreach (kr_modi_fuer_kategorien(MODI_AUSWAHL) as $k => $label): ?>
                        <option value="<?= $k ?>" <?= $filterModus === $k ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button type="submit">Kategorie anlegen</button>
        </form>
        <p class="muted">Oder die Fragen gleich mit KI erstellen lassen:</p>
        <a class="ki-btn" href="fragen_ki.php">Mit KI erstellen</a>
    </div>

    <div class="panel">
        <h2>Alle Kategorien</h2>
        <p>
            <a href="fragen.php" class="small-tab<?= $filterModus === '' ? ' on' : '' ?>">Alle</a>
            <?php foreach (kr_modi_fuer_kategorien(MODI_AUSWAHL) as $k => $label): ?>
                <a href="?modus=<?= $k ?>" class="small-tab<?= $filterModus === $k ? ' on' : '' ?>"><?= htmlspecialchars($label) ?></a>
            <?php endforeach; ?>
        </p>
        <input type="search" id="katSearch" placeholder="Kategorie suchen …" autocomplete="off">
        <table id="katTable">
            <tr><th>Name</th><th>Fragen</th><th></th></tr>
            <?php foreach (array_filter($categories, fn($c) => $filterModus === '' || $c['modus'] === $filterModus) as $c): ?>
                <tr data-name="<?= htmlspecialchars(mb_strtolower($c['name'])) ?>">
                    <td>
                        <a href="?cat=<?= (int)$c['id'] ?>"><?= htmlspecialchars($c['name']) ?></a>
                        <span class="muted">[<?= htmlspecialchars(MODI_AUSWAHL[$c['modus']] ?? 'Quiz-Duell') ?>]</span>
                        <?php if ($c['owner_id'] === $me): ?><span class="muted">(deine<?= $c['geteilt'] ? ', geteilt' : '' ?>)</span><?php endif; ?>
                        <?php if (!empty($c['tags'])): ?>
                            <?php foreach (explode(',', $c['tags']) as $t): if (!isset(PAKET_TAGS[$t])) continue; ?>
                                <span class="muted">[<?= htmlspecialchars(PAKET_TAGS[$t]) ?>]</span>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </td>
                    <td><?= (int)$c['qcount'] ?><br><span class="muted">👍 <?= (int)$c['gut'] ?></span></td>
                    <td>
                        <?php if ($c['owner_id'] === $me): ?>
                            <div class="actions">
                                <form method="post" class="inline" onsubmit="return confirm('Kategorie mit allen Fragen löschen?')">
                                    <input type="hidden" name="action" value="delete_category">
                                    <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                                    <button class="danger small" type="submit">Löschen</button>
                                </form>
                            </div>
                        <?php endif; ?>
                        <?php if ($c['owner_id'] !== $me): ?>
                            <form method="post" class="inline">
                                <input type="hidden" name="action" value="copy_category">
                                <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                                <button class="small" type="submit">Kopieren</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>

    <?php if ($selected): ?>
        <div class="panel">
            <h2>Fragen: <?= htmlspecialchars($selected['name']) ?></h2>
            <?php if ($isOwner): ?>
                <?php if ($katModusF !== 'last_man_standing'): ?>
                <a class="ki-btn" href="fragen_ki.php?kategorie=<?= urlencode($selected['name']) ?>">KI-Fragen für „<?= htmlspecialchars($selected['name']) ?>“ generieren</a>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($isOwner): ?>
                <form method="post" class="inline">
                    <input type="hidden" name="action" value="toggle_share">
                    <input type="hidden" name="cat" value="<?= (int)$selected['id'] ?>">
                    <button class="small" type="submit"><?= $selected['geteilt'] ? 'Freigabe zurücknehmen' : 'Für alle freigeben' ?></button>
                </form>
                <form method="post">
                    <input type="hidden" name="action" value="set_tags">
                    <input type="hidden" name="cat" value="<?= (int)$selected['id'] ?>">
                    <?php $aktiv = array_filter(explode(',', (string)$selected['tags'])); ?>
                    <?php foreach (PAKET_TAGS as $k => $label): ?>
                        <label style="display:inline-block;margin-right:12px"><input type="checkbox" name="tags[]" value="<?= $k ?>" <?= in_array($k, $aktiv, true) ? 'checked' : '' ?>> <?= htmlspecialchars($label) ?></label>
                    <?php endforeach; ?>
                    <button class="small" type="submit">Tags speichern</button>
                </form>
            <?php else: ?>
                <p class="muted">Tags: <?= htmlspecialchars(implode(', ', array_map(fn($t) => PAKET_TAGS[$t] ?? '', array_filter(explode(',', (string)$selected['tags']))))) ?: '–' ?></p>
                <form method="post">
                    <input type="hidden" name="action" value="gut">
                    <input type="hidden" name="cat" value="<?= (int)$selected['id'] ?>">
                    <button class="small" type="submit">👍 Funktioniert gut</button>
                </form>
            <?php endif; ?>
            <p class="muted">Teil-Link (wer den Link öffnet, kann die Kategorie kopieren):</p>
            <input type="text" readonly onclick="this.select()" value="<?= htmlspecialchars('https://' . $_SERVER['HTTP_HOST'] . '/shared/fragen/vorschau.php?cat=' . (int)$selected['id']) ?>">

            <?php if ($isOwner): ?>
                <?php if ($editQ): ?>
                    <h3>Frage bearbeiten</h3>
                    <p class="muted"><?= htmlspecialchars(MODUS_HINWEIS[$katModusF] ?? '') ?></p>
                    <form method="post" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="edit_question">
                        <input type="hidden" name="cat" value="<?= (int)$selected['id'] ?>">
                        <input type="hidden" name="qid" value="<?= (int)$editQ['id'] ?>">
                        <?php if (!in_array($selected['modus'] ?? 'quiz', ['higher_lower', 'last_man_standing'], true)): ?>
                        <label>Punkte
                            <select name="points" required>
                                <?php foreach ([100, 200, 300, 400, 500, 600, 1000] as $p): ?>
                                    <option value="<?= $p ?>" <?= $editQ['points'] == $p ? 'selected' : '' ?>><?= $p ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <?php endif; ?>
                        <label><?= in_array($selected['modus'] ?? 'quiz', ['higher_lower', 'last_man_standing'], true) ? (($selected['modus'] ?? '') === 'last_man_standing' ? 'Begriff' : 'Name des Motivs') : 'Frage' ?>
                            <textarea name="question" required><?= htmlspecialchars($editQ['question']) ?></textarea>
                        </label>
                        <label><?= (($selected['modus'] ?? 'quiz') === 'higher_lower') ? 'Herzen (Zahl, 1 bis 1000)' : (($selected['modus'] ?? '') === 'last_man_standing' ? 'Alternative Schreibweisen (optional, kommasepariert)' : 'Antwort') ?>
                            <textarea name="answer" <?= $katModusF === 'last_man_standing' ? '' : 'required' ?>><?= htmlspecialchars($editQ['answer']) ?></textarea>
                        </label>
                        <?php if ($katModusF === 'aktivitaet'): ?>
                        <label>Tabu-Wörter für den Activity-Modus (optional, durch Komma getrennt)
                            <input type="text" name="tabu" maxlength="300" value="<?= htmlspecialchars((string)($editQ['tabu'] ?? '')) ?>" placeholder="Hund, bellen, Knochen">
                        </label>
                        <?php endif; ?>
                        <?php if (in_array($katModusF, ['quiz', 'punkte'], true)): ?>
                        <label>Spotify-Link (optional, der Song ist die Frage)
                            <input type="url" name="spotify_url" value="<?= htmlspecialchars($editQ['spotify_url'] ?? '') ?>" placeholder="https://open.spotify.com/track/...">
                        </label>
                        <?php endif; ?>
                        <label><?= $katModusF === 'last_man_standing' ? 'Bild (wird nach richtiger Antwort angezeigt)' : 'Bild (optional)' ?>
                            <?php if ($editQ['image_url']): ?>
                                <?= mediaThumb($editQ['image_url']) ?>
                            <?php endif; ?>
                            <input type="file" name="image" accept="<?= $katModusF === 'last_man_standing' ? 'image/*' : 'image/*,audio/*,video/*' ?>">
                        </label>
                        <button type="submit">Speichern</button>
                        <a href="?cat=<?= (int)$selected['id'] ?>" class="muted" style="margin-left:10px;">Abbrechen</a>
                    </form>
                <?php else: ?>
                    <h3>Neue Frage hinzufügen</h3>
                    <p class="muted"><?= htmlspecialchars(MODUS_HINWEIS[$katModusF] ?? '') ?></p>
                    <form method="post" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="add_question">
                        <input type="hidden" name="cat" value="<?= (int)$selected['id'] ?>">
                        <?php if (!in_array($selected['modus'] ?? 'quiz', ['higher_lower', 'last_man_standing'], true)): ?>
                        <label>Punkte
                            <select name="points" required>
                                <?php foreach ([100, 200, 300, 400, 500, 600, 1000] as $p): ?>
                                    <option value="<?= $p ?>"><?= $p ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <?php endif; ?>
                        <label><?= in_array($selected['modus'] ?? 'quiz', ['higher_lower', 'last_man_standing'], true) ? (($selected['modus'] ?? '') === 'last_man_standing' ? 'Begriff' : 'Name des Motivs') : 'Frage' ?>
                            <textarea name="question" required></textarea>
                        </label>
                        <label><?= (($selected['modus'] ?? 'quiz') === 'higher_lower') ? 'Herzen (Zahl, 1 bis 1000)' : (($selected['modus'] ?? '') === 'last_man_standing' ? 'Alternative Schreibweisen (optional, kommasepariert)' : 'Antwort') ?>
                            <textarea name="answer" <?= $katModusF === 'last_man_standing' ? '' : 'required' ?>></textarea>
                        </label>
                        <?php if ($katModusF === 'aktivitaet'): ?>
                        <label>Tabu-Wörter für den Activity-Modus (optional, durch Komma getrennt)
                            <input type="text" name="tabu" maxlength="300" value="<?= htmlspecialchars((string)($editQ['tabu'] ?? '')) ?>" placeholder="Hund, bellen, Knochen">
                        </label>
                        <?php endif; ?>
                        <?php if (in_array($katModusF, ['quiz', 'punkte'], true)): ?>
                        <label>Spotify-Link (optional, der Song ist die Frage)
                            <input type="url" name="spotify_url" placeholder="https://open.spotify.com/track/...">
                        </label>
                        <?php endif; ?>
                        <label><?= $katModusF === 'last_man_standing' ? 'Bild (wird nach richtiger Antwort angezeigt)' : 'Bild (optional)' ?>
                            <input type="file" name="image" accept="<?= $katModusF === 'last_man_standing' ? 'image/*' : 'image/*,audio/*,video/*' ?>">
                        </label>
                        <button type="submit">Frage hinzufügen</button>
                    </form>
                <?php endif; ?>
            <?php else: ?>
                <p class="muted">Diese Kategorie gehört jemand anderem. Du kannst sie nur ansehen.</p>
            <?php endif; ?>

            <table>
                <tr><th><?= $katModusF === 'last_man_standing' ? 'Begriff' : 'Punkte' ?></th><th><?= $katModusF === 'last_man_standing' ? 'Alternative Schreibweisen' : 'Frage' ?></th><th><?= $katModusF === 'last_man_standing' ? 'Bild' : 'Antwort' ?></th><?php if ($katModusF !== 'last_man_standing'): ?><th>Bild</th><?php endif; ?><th></th></tr>
                <?php foreach ($questions as $q): ?>
                    <tr>
                        <?php if ($katModusF !== 'last_man_standing'): ?><td><?= (int)$q['points'] ?></td><?php endif; ?>
                        <td><?= nl2br(htmlspecialchars($q['question'])) ?>
                            <?php if (!empty($q['spotify_url'])): ?><div class="muted">🎵 Spotify-Song</div><?php endif; ?>
                        </td>
                        <td><?= nl2br(htmlspecialchars($q['answer'])) ?></td>
                        <?php if ($katModusF === 'last_man_standing'): ?>
                            <td><?php if (!empty($q['image_url'])): ?><?= mediaThumb($q['image_url']) ?><?php else: ?>–<?php endif; ?></td>
                        <?php else: ?>
                            <td><?php if (!empty($q['image_url'])): ?><?= mediaThumb($q['image_url']) ?><?php endif; ?></td>
                        <?php endif; ?>
                        <td>
                            <?php if ($isOwner): ?>
                                <div class="actions">
                                    <a href="?cat=<?= (int)$selected['id'] ?>&edit_q=<?= (int)$q['id'] ?>" class="btn small" style="background:#7b2ff7;color:#fff;padding:6px 10px;border-radius:8px;text-decoration:none;">Bearbeiten</a>
                                    <form method="post" class="inline" onsubmit="return confirm('Frage löschen?')">
                                        <input type="hidden" name="action" value="delete_question">
                                        <input type="hidden" name="cat" value="<?= (int)$selected['id'] ?>">
                                        <input type="hidden" name="id" value="<?= (int)$q['id'] ?>">
                                        <button class="danger small" type="submit">Löschen</button>
                                    </form>
                                </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>
    <?php endif; ?>
<script>
// Kategorie-Suche: filtert die Liste beim Tippen (ohne Groß-/Kleinschreibung)
(function () {
    const input = document.getElementById('katSearch');
    const rows = document.querySelectorAll('#katTable tr[data-name]');
    if (!input) return;
    input.addEventListener('input', function () {
        const q = input.value.trim().toLowerCase();
        rows.forEach(function (r) {
            r.style.display = (q === '' || r.dataset.name.includes(q)) ? '' : 'none';
        });
    });
})();
</script>
</body>
</html>
<!-- Version 2.2 -->