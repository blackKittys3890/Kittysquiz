<?php
// Version 2.9
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);
// modes/quiz/quiz.php – Quiz-Duell (Kahoot-artig). NUR Lehrkräfte können Räume starten, Fragen anlegen und steuern.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/dev_panel_lib.php';
require_once dirname(__DIR__, 2) . '/referral_lib.php';
require_once dirname(__DIR__, 2) . '/achievements_lib.php';
require_once dirname(__DIR__, 2) . '/weekly_lib.php';

require_once __DIR__ . '/quiz_lib.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) {
    // Ohne Anmeldung: Schüler können über den Raum-Code als Gast beitreten (Name, kein Konto)
    $gcode = strtoupper(trim((string)($_GET['code'] ?? $_POST['code'] ?? '')));
    if (isset($_GET['api']) || isset($_POST['act'])) {
        json_out(['ok' => false, 'error' => 'Bitte die Seite neu laden und mit Namen beitreten.'], 401);
    }
    if ($gcode === '' || !qq('SELECT 1 FROM kr_rooms WHERE code = ?', [$gcode])->fetchColumn()) {
        header('Location: /index.php');
        exit;
    }
    $gerr = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guest_name'])) {
        $gname = trim((string)$_POST['guest_name']);
        $glen = mb_strlen($gname);
        if ($glen >= 2 && $glen <= 20) {
            $_SESSION['discord_user'] = [
                'id' => 'guest_' . bin2hex(random_bytes(8)),
                'name' => $gname,
                'username' => $gname,
                'avatar' => null,
                'premium' => 0,
                'decoration' => null,
                'guest' => true,
            ];
            header('Location: /modes/quiz/quiz.php?code=' . urlencode($gcode));
            exit;
        }
        $gerr = 'Bitte 2 bis 20 Zeichen eingeben.';
    }
    ?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<link rel="icon" href="/icon.ico" type="image/x-icon">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Quiz-Duell beitreten</title>
<link rel="stylesheet" href="/css/quiz.css?v=1">
    <link rel="stylesheet" href="/css/theme.css?v=1">
</head>
<body>
<div class="wrap">
    <h1>Quiz-Duell</h1>
    <div class="card">
        <p>Raum <strong><?= h($gcode) ?></strong> · Gib deinen Namen ein, um mitzuspielen. Du brauchst kein Konto.</p>
        <?php if ($gerr !== ''): ?><p class="err"><?= h($gerr) ?></p><?php endif; ?>
        <form method="post" action="/modes/quiz/quiz.php?code=<?= h(urlencode($gcode)) ?>">
            <input name="guest_name" maxlength="20" placeholder="Dein Name" required>
            <button class="btn" type="submit">Beitreten</button>
        </form>
    </div>
</div>
</body>
</html>
    <?php
    exit;
}
$me = (string)$user['id'];
$myName = (string)($user['name'] ?? $user['username'] ?? 'Gast');
$isGuest = !empty($user['guest']);
$isTeacher = !$isGuest && (int)qq('SELECT is_teacher FROM kr_profiles WHERE user_key = ?', [$me])->fetchColumn() === 1;

// Vorlagen für Lehrkräfte: [Frage, richtig, falsch 1, falsch 2, falsch 3]
const QUIZ_SETS = [
    'mathe' => ['label' => 'Mathe', 'items' => [
        ['Was ist 7 × 8?', '56', '54', '63', '48'],
        ['Was ist 144 ÷ 12?', '12', '11', '14', '16'],
        ['Wie viel sind 25 % von 200?', '50', '25', '40', '75'],
        ['Was ist die Quadratwurzel aus 81?', '9', '8', '7', '10'],
        ['Was ist 2³?', '8', '6', '9', '4'],
        ['Wie viele Grad hat ein voller Kreis?', '360', '180', '270', '90'],
        ['Was ergibt 15 + 27?', '42', '40', '32', '52'],
        ['Wie viele Ecken hat ein Würfel?', '8', '6', '12', '4'],
        ['Was ist 1000 − 386?', '614', '624', '586', '714'],
        ['Wie viele Seiten hat ein Dreieck?', '3', '4', '5', '2'],
    ]],
    'fussball' => ['label' => 'Fußball', 'items' => [
        ['Wie viele Spieler stehen pro Team auf dem Feld?', '11', '10', '12', '9'],
        ['Wie lange dauert ein reguläres Spiel ohne Nachspielzeit?', '90 Minuten', '60 Minuten', '45 Minuten', '120 Minuten'],
        ['Wie viele Halbzeiten hat ein Spiel?', '2', '1', '3', '4'],
        ['Welche Karte gibt es für eine Verwarnung?', 'Gelb', 'Rot', 'Grün', 'Blau'],
        ['Wie viele Punkte gibt ein Sieg in der Bundesliga?', '3', '1', '2', '4'],
        ['Wie viele Tore erzielt man mit einem Hattrick?', '3', '2', '4', '5'],
        ['Wie breit ist ein Standard-Fußballtor?', '7,32 m', '5 m', '6 m', '8 m'],
        ['Wie viele Minuten dauert eine reguläre Halbzeit?', '45', '30', '40', '60'],
        ['In welchem Land fand die WM 2014 statt?', 'Brasilien', 'Argentinien', 'Südafrika', 'Russland'],
        ['Welche Mannschaft gewann die WM 2014?', 'Deutschland', 'Argentinien', 'Brasilien', 'Niederlande'],
    ]],
];

// ---------- Fragen-Bank (nur Lehrkräfte) ----------
if (isset($_GET['bank'])) {
    if (!$isTeacher) {
        http_response_code(403);
        exit('Die Fragen-Bank ist nur für Lehrkräfte.');
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $act = $_POST['action'] ?? '';
        if ($act === 'add_q') {
            $question = trim((string)($_POST['question'] ?? ''));
            $correct = trim((string)($_POST['correct'] ?? ''));
            $w1 = trim((string)($_POST['w1'] ?? ''));
            $w2 = trim((string)($_POST['w2'] ?? ''));
            $w3 = trim((string)($_POST['w3'] ?? ''));
            $secs = max(5, min(60, (int)($_POST['seconds'] ?? 20)));
            $img = trim((string)($_POST['image_url'] ?? ''));
            $imgOk = $img === '' || (strlen($img) <= 500 && preg_match('#^https://#i', $img) && filter_var($img, FILTER_VALIDATE_URL));
            if (!$imgOk) {
                $_SESSION['quiz_msg'] = 'Die Bild-Adresse muss mit https:// beginnen.';
            } elseif ($question !== '' && $correct !== '' && $w1 !== '' && $w2 !== '' && $w3 !== '') {
                qq('INSERT INTO kr_quiz_questions (owner_key, question, correct, wrong1, wrong2, wrong3, seconds, image_url) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [
                    $me, mb_substr($question, 0, 500), mb_substr($correct, 0, 200), mb_substr($w1, 0, 200),
                    mb_substr($w2, 0, 200), mb_substr($w3, 0, 200), $secs, $img !== '' ? $img : null,
                ]);
                $_SESSION['quiz_msg'] = 'Frage gespeichert.';
            } else {
                $_SESSION['quiz_msg'] = 'Bitte Frage und alle 4 Antworten ausfüllen.';
            }
        } elseif ($act === 'load_set') {
            $setKey = (string)($_POST['set'] ?? '');
            if (!isset(QUIZ_SETS[$setKey])) {
                $_SESSION['quiz_msg'] = 'Diese Vorlage gibt es nicht.';
            } else {
                foreach (QUIZ_SETS[$setKey]['items'] as $it) {
                    qq('INSERT INTO kr_quiz_questions (owner_key, question, correct, wrong1, wrong2, wrong3, seconds) VALUES (?, ?, ?, ?, ?, ?, 20)', [
                        $me, $it[0], $it[1], $it[2], $it[3], $it[4],
                    ]);
                }
                $_SESSION['quiz_msg'] = QUIZ_SETS[$setKey]['label'] . ': ' . count(QUIZ_SETS[$setKey]['items']) . ' Fragen hinzugefügt.';
            }
        } elseif ($act === 'del_q') {
            qq('DELETE FROM kr_quiz_questions WHERE id = ? AND owner_key = ?', [(int)($_POST['id'] ?? 0), $me]);
            $_SESSION['quiz_msg'] = 'Frage gelöscht.';
        }
        header('Location: /modes/quiz/quiz.php?bank=1');
        exit;
    }
    $list = qq('SELECT id, question, correct, seconds FROM kr_quiz_questions WHERE owner_key = ? ORDER BY id', [$me])->fetchAll();
    $msg = (string)($_SESSION['quiz_msg'] ?? '');
    unset($_SESSION['quiz_msg']);
    ?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Fragen-Bank · Quiz-Duell</title>

</head>
<body>
<div class="wrap">
    <p><a class="btn btn-ghost btn-small" href="/lobby.php">← Zur Lobby</a></p>
    <h1>Quiz-Duell · Fragen-Bank</h1>
    <p class="small">Deine Fragen. Nur du siehst sie. Für jede Frage gibt es eine richtige und drei falsche Antworten.</p>
    <?php if ($msg !== ''): ?><p class="notice"><?= h($msg) ?></p><?php endif; ?>

    <div class="card">
        <h2>Vorlagen</h2>
        <p class="small">Fügt fertige Fragen zu deiner Bank hinzu (je 20 Sekunden).</p>
        <?php foreach (QUIZ_SETS as $key => $set): ?>
            <form method="post" style="display:inline">
                <input type="hidden" name="action" value="load_set">
                <input type="hidden" name="set" value="<?= h($key) ?>">
                <button class="btn" type="submit">+ <?= h($set['label']) ?>-Fragen</button>
            </form>
        <?php endforeach; ?>
    </div>

    <form method="post" class="card">
        <input type="hidden" name="action" value="add_q">
        <label>Frage<textarea name="question" maxlength="500" required></textarea></label>
        <label>Richtige Antwort<input name="correct" maxlength="200" required></label>
        <label>Falsche Antwort 1<input name="w1" maxlength="200" required></label>
        <label>Falsche Antwort 2<input name="w2" maxlength="200" required></label>
        <label>Falsche Antwort 3<input name="w3" maxlength="200" required></label>
        <label>Sekunden zum Antworten (5 bis 60)<input type="number" name="seconds" min="5" max="60" value="20"></label>
        <label>Bild-Adresse für die Bild-Enthüllung (optional, https://)<input name="image_url" maxlength="500" placeholder="https://…"></label>
        <p class="small">Das Bild wird während der Frage Stück für Stück sichtbar und ganz bei der Auflösung.</p>
        <button class="btn" type="submit">Frage speichern</button>
    </form>

    <div class="card">
        <h2>Deine Fragen (<?= count($list) ?>)</h2>
        <?php if (!$list): ?><p class="small">Noch keine Fragen.</p><?php endif; ?>
        <?php foreach ($list as $row): ?>
            <div class="row">
                <div><?= h($row['question']) ?><div class="small">Richtig: <?= h($row['correct']) ?> · <?= (int)$row['seconds'] ?> s</div></div>
                <form method="post" style="margin:0">
                    <input type="hidden" name="action" value="del_q">
                    <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                    <button class="btn btn-ghost" type="submit">Löschen</button>
                </form>
            </div>
        <?php endforeach; ?>
    </div>
</div>
</body>
</html>
    <?php
    exit;
}

// ---------- Quiz-Duell anlegen (nur Lehrkräfte) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
    if (!$isTeacher) {
        http_response_code(403);
        exit('Nur Lehrkräfte können ein Quiz-Duell starten.');
    }
    do {
        $newCode = strtoupper(substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 6));
    } while (qq('SELECT 1 FROM kr_rooms WHERE code = ?', [$newCode])->fetchColumn());
    qq('INSERT INTO kr_rooms (code, host_id, mode) VALUES (?, ?, ?)', [$newCode, $me, 'quiz']);
    $newId = (int)db()->lastInsertId();
    qq("INSERT IGNORE INTO kr_quiz_state (room_id, phase, qno, phase_ms) VALUES (?, 'lobby', 0, 0)", [$newId]);
    header('Location: /modes/quiz/quiz.php?code=' . $newCode);
    exit;
}

$code = strtoupper(trim((string)($_GET['code'] ?? $_POST['code'] ?? '')));

// ---------- Startseite ohne Raum ----------
if ($code === '') {
    ?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Quiz-Duell</title>

</head>
<body>
<div class="wrap">
    <p><a class="btn btn-ghost btn-small" href="/lobby.php">← Zur Lobby</a></p>
    <h1>Quiz-Duell</h1>
    <?php if ($isTeacher): ?>
        <div class="card">
            <form method="post" action="/modes/quiz/quiz.php">
                <input type="hidden" name="action" value="create">
                <button class="btn" type="submit">Neues Quiz-Duell starten</button>
            </form>
            <p><a href="/modes/quiz/quiz.php?bank=1">Fragen-Bank öffnen</a></p>
        </div>
    <?php endif; ?>
    <div class="card">
        <form method="get" action="/modes/quiz/quiz.php">
            <label>Raum-Code eingeben<br><input name="code" maxlength="10" required></label>
            <button class="btn" type="submit">Beitreten</button>
        </form>
    </div>
</div>
</body>
</html>
    <?php
    exit;
}

// ---------- Raum ----------
$room = qq('SELECT id, host_id FROM kr_rooms WHERE code = ?', [$code])->fetch();
if (!$room) {
    die('Raum nicht gefunden. <a href="/modes/quiz/quiz.php">Zurück</a>');
}
$rid = (int)$room['id'];
$hostId = (string)$room['host_id'];
// Developer-Modus: der Host handelt für ein eigenes Testkonto (Parameter as)
$asKey = dev_act_as($code);
if ($asKey !== null) {
    $me = $asKey;
    $isTeacher = false;
    $myName = (string)(qq('SELECT display_name FROM kr_test_users WHERE user_key = ?', [$asKey])->fetchColumn() ?: 'Testkonto');
}
$isHost = $isTeacher && $hostId === $me;
// Zuschauer: sehen alles, werden aber nicht als Mitspieler geführt
$isSpectator = !$isHost && isset($_GET['zuschauer']);

qq("INSERT IGNORE INTO kr_quiz_state (room_id, phase, qno, phase_ms) VALUES (?, 'lobby', 0, 0)", [$rid]);

// Spieler (auch Gäste) im Raum eintragen
if (!$isHost && !$isSpectator) {
    qq('INSERT INTO kr_room_players (room_id, discord_id, username, avatar, premium, decoration, team_id, last_seen)
        VALUES (?, ?, ?, ?, ?, ?, NULL, NOW())
        ON DUPLICATE KEY UPDATE username = VALUES(username), last_seen = NOW()', [
        $rid, $me, $myName, $user['avatar'] ?? null, (int)($user['premium'] ?? 0), $user['decoration'] ?? null,
    ]);
}

// ---------- Schritte (POST mit act) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['act'])) {
    $act = (string)$_POST['act'];
    if ($isSpectator) json_out(['ok' => false, 'error' => 'Zuschauer spielen nicht mit.'], 403);
    if (in_array($act, ['start', 'advance'], true) && !$isHost) {
        json_out(['ok' => false, 'error' => 'Nur die Lehrkraft steuert das Quiz.'], 403);
    }
    if ($act === 'start') {
        $res = quiz_start($rid, $me, !empty($_POST['buzzer']));
    } elseif ($act === 'advance') {
        $res = quiz_advance($rid, $me, !empty($_POST['force']));
    } elseif ($act === 'answer') {
        if ($isHost) json_out(['ok' => false, 'error' => 'Die Lehrkraft spielt nicht mit.'], 403);
        $res = quiz_answer($rid, $me, (int)($_POST['choice'] ?? -1));
    } elseif ($act === 'buzz') {
        if ($isHost) json_out(['ok' => false, 'error' => 'Die Lehrkraft spielt nicht mit.'], 403);
        $res = quiz_buzz($rid, $me, $myName);
    } elseif ($act === 'joker' || $act === 'emoji') {
        if ($isHost) json_out(['ok' => false, 'error' => 'Die Lehrkraft spielt nicht mit.'], 403);
        $res = $act === 'joker'
            ? quiz_joker($rid, $me)
            : quiz_emoji($rid, $me, $myName, (string)($_POST['emoji'] ?? ''));
    } else {
        json_out(['ok' => false, 'error' => 'Unbekannte Aktion.'], 400);
    }
    json_out($res, $res['ok'] ? 200 : 409);
}

// ---------- Zustand (JSON) ----------
if (isset($_GET['api']) && $_GET['api'] === 'state') {
    json_out(quiz_payload($rid, $me, $isHost, $hostId, $isSpectator));
}

// ---------- Rangliste als CSV (nur Lehrkraft) ----------
if (isset($_GET['csv']) && $isHost) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="quiz-' . $code . '.csv"');
    echo "\xEF\xBB\xBF";
    $fp = fopen('php://output', 'w');
    fputcsv($fp, ['Platz', 'Name', 'Punkte'], ';');
    foreach (quiz_ranking($rid, $hostId) as $i => $r) {
        fputcsv($fp, [$i + 1, $r['name'], $r['score']], ';');
    }
    fclose($fp);
    exit;
}

$joinLink = 'https://kittysquiz.app/modes/quiz/quiz.php?code=' . $code;
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Quiz-Duell <?= h($code) ?></title>

</head>
<body>
<div class="wrap">
    <p><a class="btn btn-ghost btn-small" href="/lobby.php">← Zur Lobby</a><?php if ($isHost): ?> · <a href="/modes/quiz/quiz.php?bank=1">Fragen-Bank</a><?php endif; ?></p>
    <div id="root"></div>
    <div id="flash"></div>
</div>
<script src="/js/vendor/qrcode.js"></script>
<script>
const CODE = <?= json_encode($code) ?>;
const JOIN_LINK = <?= json_encode($joinLink) ?>;
const IS_HOST = <?= $isHost ? 'true' : 'false' ?>;
const IS_SPEC = <?= $isSpectator ? 'true' : 'false' ?>;
const IS_GUEST = <?= $isGuest ? 'true' : 'false' ?>;
const IS_TEST = <?= !empty($_SESSION['discord_user']['test']) ? 'true' : 'false' ?>;
</script>
<script src="/js/quiz.js?v=2"></script>
<?php require_once dirname(__DIR__, 2) . '/dev_panel_lib.php'; echo dev_panel(strtoupper($_GET['code'] ?? ''), $_SERVER['REQUEST_URI'] ?? '/'); ?>
</body>
</html>

<!-- Version 2.9 -->