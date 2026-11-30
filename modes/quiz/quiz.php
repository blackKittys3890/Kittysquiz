<?php
// Version 2.8
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);
// modes/quiz/quiz.php – Quiz-Duell (Kahoot-artig). NUR Lehrkräfte können Räume starten, Fragen anlegen und steuern.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/dev_panel_lib.php';
require_once dirname(__DIR__, 2) . '/referral_lib.php';
require_once dirname(__DIR__, 2) . '/achievements_lib.php';
require_once dirname(__DIR__, 2) . '/weekly_lib.php';

const QUIZ_GRACE_MS = 500;      // Kulanzzeit nach Ablauf der Zeit
const QUIZ_REVEAL_MS = 6000;    // Anzeige der Auflösung, bevor es weitergeht
const QUIZ_AWAY_S = 30;         // Spieler gilt als weg, wenn 30 s kein Kontakt

function qq(string $sql, array $p = []): PDOStatement
{
    $s = db()->prepare($sql);
    $s->execute($p);
    return $s;
}

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function now_ms(): int
{
    return (int)round(microtime(true) * 1000);
}

function json_out(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function quiz_row(int $rid): array
{
    return qq('SELECT phase, qno, phase_ms, buzzer, buzz_by, buzz_name, buzz_qno FROM kr_quiz_state WHERE room_id = ?', [$rid])->fetch()
        ?: ['phase' => 'lobby', 'qno' => 0, 'phase_ms' => 0, 'buzzer' => 0, 'buzz_by' => null, 'buzz_name' => null, 'buzz_qno' => null];
}

// Buzzer: der erste Spieler pro Frage übernimmt die Antwort
function quiz_buzz(int $rid, string $me, string $name): array
{
    $st = quiz_row($rid);
    if ($st['phase'] !== 'question' || (int)$st['buzzer'] !== 1) return ['ok' => false, 'error' => 'Der Buzzer ist gerade nicht aktiv.'];
    $qno = (int)$st['qno'];
    $item = quiz_item($rid, $qno);
    if (!$item || (now_ms() - (int)$st['phase_ms']) > $item['seconds'] * 1000 + QUIZ_GRACE_MS) {
        return ['ok' => false, 'error' => 'Zu spät.'];
    }
    $upd = qq('UPDATE kr_quiz_state SET buzz_by = ?, buzz_name = ?, buzz_qno = ? WHERE room_id = ? AND (buzz_qno IS NULL OR buzz_qno <> ?)',
        [$me, mb_substr($name, 0, 20), $qno, $rid, $qno]);
    if ($upd->rowCount() === 0) return ['ok' => false, 'error' => 'Ein anderes Team war schneller.'];
    return ['ok' => true];
}

function quiz_count(int $rid): int
{
    return (int)qq('SELECT COUNT(*) FROM kr_quiz_items WHERE room_id = ?', [$rid])->fetchColumn();
}

function quiz_item(int $rid, int $qno): ?array
{
    $r = qq('SELECT qno, question, opts, correct, seconds, image_url FROM kr_quiz_items WHERE room_id = ? AND qno = ?', [$rid, $qno])->fetch();
    if (!$r) return null;
    return [
        'question' => (string)$r['question'],
        'image' => $r['image_url'] ? (string)$r['image_url'] : null,
        'opts' => json_decode((string)$r['opts'], true) ?: [],
        'correct' => (int)$r['correct'],
        'seconds' => (int)$r['seconds'],
    ];
}

function active_player_count(int $rid, string $hostId): int
{
    return (int)qq(
        'SELECT COUNT(*) FROM kr_room_players WHERE room_id = ? AND discord_id <> ? AND last_seen >= NOW() - INTERVAL ' . QUIZ_AWAY_S . ' SECOND',
        [$rid, $hostId]
    )->fetchColumn();
}

function answered_count(int $rid, int $qno): int
{
    return (int)qq('SELECT COUNT(*) FROM kr_quiz_answers WHERE room_id = ? AND qno = ?', [$rid, $qno])->fetchColumn();
}

function quiz_ranking(int $rid, string $hostId): array
{
    $rows = qq(
        'SELECT p.discord_id AS id, p.username AS name, COALESCE(SUM(a.points), 0) AS score
         FROM kr_room_players p
         LEFT JOIN kr_quiz_answers a ON a.room_id = p.room_id AND a.discord_id = p.discord_id
         WHERE p.room_id = ? AND p.discord_id <> ?
         GROUP BY p.discord_id, p.username
         ORDER BY score DESC, p.username ASC',
        [$rid, $hostId]
    )->fetchAll();
    return array_map(fn($r) => ['id' => (string)$r['id'], 'name' => (string)$r['name'], 'score' => (int)$r['score']], $rows);
}

// Start: Fragen der Lehrkraft in zufälliger Antwortreihenfolge als Momentaufnahme für diesen Raum speichern
function quiz_start(int $rid, string $me, bool $buzzer = false): array
{
    $bank = qq('SELECT question, correct, wrong1, wrong2, wrong3, seconds, image_url FROM kr_quiz_questions WHERE owner_key = ? ORDER BY id', [$me])->fetchAll();
    if (!$bank) return ['ok' => false, 'error' => 'Du hast noch keine Fragen. Lege sie zuerst unter „Fragen-Bank“ an.'];

    qq('DELETE FROM kr_quiz_answers WHERE room_id = ?', [$rid]);
    qq('DELETE FROM kr_quiz_items WHERE room_id = ?', [$rid]);
    qq('DELETE FROM kr_quiz_jokers WHERE room_id = ?', [$rid]);
    qq('DELETE FROM kr_quiz_emojis WHERE room_id = ?', [$rid]);

    foreach ($bank as $i => $b) {
        $opts = [(string)$b['correct'], (string)$b['wrong1'], (string)$b['wrong2'], (string)$b['wrong3']];
        $order = [0, 1, 2, 3];
        shuffle($order);
        $shuffled = array_map(fn($k) => $opts[$k], $order);
        $correct = (int)array_search(0, $order, true);
        qq('INSERT INTO kr_quiz_items (room_id, qno, question, opts, correct, seconds, image_url) VALUES (?, ?, ?, ?, ?, ?, ?)', [
            $rid, $i, (string)$b['question'], json_encode($shuffled, JSON_UNESCAPED_UNICODE), $correct, (int)$b['seconds'], $b['image_url'] ?: null,
        ]);
    }
    qq("UPDATE kr_quiz_state SET phase = 'question', qno = 0, phase_ms = ?, buzzer = ?, buzz_by = NULL, buzz_name = NULL, buzz_qno = NULL WHERE room_id = ?",
        [now_ms(), $buzzer ? 1 : 0, $rid]);
    return ['ok' => true];
}

// Phasen weiterschalten: Frage → Auflösung → nächste Frage → Ergebnis
function quiz_advance(int $rid, string $hostId, bool $force): array
{
    $st = quiz_row($rid);
    $now = now_ms();
    $phaseMs = (int)$st['phase_ms'];
    $qno = (int)$st['qno'];

    if ($st['phase'] === 'question') {
        $item = quiz_item($rid, $qno);
        if (!$item) return ['ok' => false, 'error' => 'Frage fehlt.'];
        $over = ($phaseMs + $item['seconds'] * 1000 - $now) <= 0;
        $active = active_player_count($rid, $hostId);
        $all = $active > 0 && answered_count($rid, $qno) >= $active;
        if ((int)($st['buzzer'] ?? 0) === 1 && answered_count($rid, $qno) >= 1) $all = true; // Buzzer hat geantwortet
        if (!$force && !$over && !$all) return ['ok' => false, 'error' => 'Noch nicht alle geantwortet.'];
        qq("UPDATE kr_quiz_state SET phase = 'reveal', phase_ms = ? WHERE room_id = ?", [$now, $rid]);
        return ['ok' => true];
    }

    if ($st['phase'] === 'reveal') {
        if (!$force && ($now - $phaseMs) < QUIZ_REVEAL_MS) return ['ok' => false, 'error' => 'Auflösung läuft noch.'];
        if ($qno + 1 < quiz_count($rid)) {
            qq("UPDATE kr_quiz_state SET phase = 'question', qno = ?, phase_ms = ? WHERE room_id = ?", [$qno + 1, $now, $rid]);
        } else {
            qq("UPDATE kr_quiz_state SET phase = 'done', phase_ms = ? WHERE room_id = ?", [$now, $rid]);
        }
        return ['ok' => true];
    }

    return ['ok' => false, 'error' => 'Gerade nicht möglich.'];
}

const QUIZ_EMOJIS = ['👍', '😂', '🔥', '👏', '😮'];

// 50:50-Joker: entfernt zwei falsche Antworten, einmal pro Spiel und Spieler
function quiz_joker(int $rid, string $me): array
{
    $st = quiz_row($rid);
    if ($st['phase'] !== 'question') return ['ok' => false, 'error' => 'Joker nur während einer offenen Frage.'];
    $qno = (int)$st['qno'];
    $item = quiz_item($rid, $qno);
    if (!$item) return ['ok' => false, 'error' => 'Frage fehlt.'];
    if (qq('SELECT 1 FROM kr_quiz_answers WHERE room_id = ? AND discord_id = ? AND qno = ?', [$rid, $me, $qno])->fetchColumn()) {
        return ['ok' => false, 'error' => 'Du hast schon geantwortet.'];
    }
    $wrong = array_values(array_diff([0, 1, 2, 3], [$item['correct']]));
    shuffle($wrong);
    $hide = array_slice($wrong, 0, 2);
    sort($hide);
    $ins = qq('INSERT IGNORE INTO kr_quiz_jokers (room_id, discord_id, qno, hidden) VALUES (?, ?, ?, ?)', [$rid, $me, $qno, implode(',', $hide)]);
    if ($ins->rowCount() === 0) return ['ok' => false, 'error' => 'Du hast deinen Joker schon benutzt.'];
    return ['ok' => true];
}

// Emoji-Reaktion, höchstens alle 2 Sekunden pro Spieler
function quiz_emoji(int $rid, string $me, string $name, string $emoji): array
{
    if (!in_array($emoji, QUIZ_EMOJIS, true)) return ['ok' => false, 'error' => 'Unbekanntes Emoji.'];
    $now = now_ms();
    $last = qq('SELECT MAX(created_ms) FROM kr_quiz_emojis WHERE room_id = ? AND discord_id = ?', [$rid, $me])->fetchColumn();
    if ($last && $now - (int)$last < 2000) return ['ok' => false, 'error' => 'Gleich nochmal.'];
    qq('DELETE FROM kr_quiz_emojis WHERE room_id = ? AND created_ms < ?', [$rid, $now - 60000]);
    qq('INSERT INTO kr_quiz_emojis (room_id, discord_id, name, emoji, created_ms) VALUES (?, ?, ?, ?, ?)', [$rid, $me, mb_substr($name, 0, 20), $emoji, $now]);
    return ['ok' => true];
}

// Antwort eines Spielers. Punkte: 1000 bei sofortiger Antwort, 500 bei Ablauf der Zeit.
function quiz_answer(int $rid, string $me, int $choice): array
{
    $st = quiz_row($rid);
    if ($st['phase'] !== 'question') return ['ok' => false, 'error' => 'Gerade keine offene Frage.'];
    if ($choice < 0 || $choice > 3) return ['ok' => false, 'error' => 'Ungültige Auswahl.'];

    $qno = (int)$st['qno'];
    $item = quiz_item($rid, $qno);
    if (!$item) return ['ok' => false, 'error' => 'Frage fehlt.'];

    $elapsed = max(0, now_ms() - (int)$st['phase_ms']);
    $limit = $item['seconds'] * 1000;
    if ($elapsed > $limit + QUIZ_GRACE_MS) return ['ok' => false, 'error' => 'Zu spät.'];

    // Buzzer-Modus: nur der Spieler, der zuerst gebuzzt hat, darf antworten
    if ((int)$st['buzzer'] === 1 && ((int)($st['buzz_qno'] ?? -1) !== $qno || ($st['buzz_by'] ?? null) !== $me)) {
        return ['ok' => false, 'error' => 'Nur wer zuerst gebuzzt hat, darf antworten.'];
    }

    $points = 0;
    if ($choice === $item['correct']) {
        $points = (int)round(1000 - 500 * min(1, $elapsed / $limit));
    }
    $ins = qq('INSERT IGNORE INTO kr_quiz_answers (room_id, discord_id, qno, choice, points, ms) VALUES (?, ?, ?, ?, ?, ?)',
        [$rid, $me, $qno, $choice, $points, $elapsed]);
    if ($ins->rowCount() === 0) return ['ok' => false, 'error' => 'Schon beantwortet.'];
    // Empfehlung: nach dem fünften verschiedenen Quiz wird dem Werbenden gutgeschrieben
    // Gäste sammeln keine Statistik, Empfehlungen, Erfolge oder Wochen-Ziele
    if (!str_starts_with($me, 'guest_')) {
        referral_check($me);
        achievement_check_answer($me, $points > 0, $elapsed);
        achievement_check_modes($me);
        achievement_check_time($me, $points > 0);
        achievement_check_streak($me, $rid);
        weekly_check($me);
    }
    return ['ok' => true];
}

// Zustand für die Anzeige. Die richtige Antwort kommt erst in der Auflösung.
function quiz_payload(int $rid, string $me, bool $isHost, string $hostId, bool $spectator = false): array
{
    $st = quiz_row($rid);
    $phase = (string)$st['phase'];
    $qno = (int)$st['qno'];

    $out = [
        'ok' => true,
        'phase' => $phase,
        'qno' => $qno,
        'total' => quiz_count($rid),
        'now' => now_ms(),
        'phase_ms' => (int)$st['phase_ms'],
        'is_host' => $isHost,
        'active' => active_player_count($rid, $hostId),
    ];

    $item = in_array($phase, ['question', 'reveal'], true) ? quiz_item($rid, $qno) : null;
    if ($item) {
        $q = ['text' => $item['question'], 'options' => $item['opts'], 'seconds' => $item['seconds'], 'image' => $item['image']];
        if ($phase === 'reveal') $q['correct'] = $item['correct'];
        $out['question'] = $q;
        $out['answered'] = answered_count($rid, $qno);
        if ($phase === 'question') {
            $out['remaining_ms'] = $item['seconds'] * 1000 - (now_ms() - (int)$st['phase_ms']);
        }
    }

    $buzzMine = ($st['buzz_by'] ?? null) === $me && (int)($st['buzz_qno'] ?? -1) === $qno;
    $out['buzzer'] = (int)($st['buzzer'] ?? 0) === 1;
    $out['buzz'] = ($item && (int)($st['buzz_qno'] ?? -1) === $qno && !empty($st['buzz_name'])) ? ['name' => (string)$st['buzz_name']] : null;
    $out['can_answer'] = !$out['buzzer'] || $buzzMine;

    $ranking = quiz_ranking($rid, $hostId);
    $myIdx = null;
    foreach ($ranking as $i => $r) {
        if ($r['id'] === $me) { $myIdx = $i; break; }
    }
    $out['my_total'] = $myIdx === null ? 0 : $ranking[$myIdx]['score'];
    $out['my_place'] = $myIdx === null ? null : $myIdx + 1;
    $out['top'] = array_map(fn($r) => ['name' => $r['name'], 'score' => $r['score']], array_slice($ranking, 0, 3));

    if ($isHost || $spectator) {
        $out['emojis'] = qq('SELECT name, emoji FROM kr_quiz_emojis WHERE room_id = ? AND created_ms >= ? ORDER BY id DESC LIMIT 8', [$rid, now_ms() - 8000])->fetchAll();
        $out['ranking'] = array_map(fn($r) => ['name' => $r['name'], 'score' => $r['score']], $ranking);
        if ($item) {
            $dist = [0, 0, 0, 0];
            $rows = qq('SELECT choice, COUNT(*) AS c FROM kr_quiz_answers WHERE room_id = ? AND qno = ? GROUP BY choice', [$rid, $qno])->fetchAll();
            foreach ($rows as $d) {
                $dist[(int)$d['choice']] = (int)$d['c'];
            }
            $out['dist'] = $dist;
        }
    } elseif (!$spectator) {
        qq('UPDATE kr_room_players SET last_seen = NOW() WHERE room_id = ? AND discord_id = ?', [$rid, $me]);
        $jk = qq('SELECT qno, hidden FROM kr_quiz_jokers WHERE room_id = ? AND discord_id = ?', [$rid, $me])->fetch();
        $out['joker_used'] = (bool)$jk;
        $out['hidden'] = ($jk && $item && (int)$jk['qno'] === $qno) ? array_map('intval', explode(',', (string)$jk['hidden'])) : [];
        if ($item && in_array($phase, ['question', 'reveal'], true)) {
            $mine = qq('SELECT choice, points FROM kr_quiz_answers WHERE room_id = ? AND discord_id = ? AND qno = ?', [$rid, $me, $qno])->fetch();
            $out['my'] = [
                'answered' => (bool)$mine,
                'points' => $mine ? (int)$mine['points'] : 0,
                'correct' => ($mine && $phase === 'reveal') ? ((int)$mine['choice'] === $item['correct']) : false,
            ];
        }
    }
    return $out;
}

// ---------- Session & Rolle ----------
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
    <p><a href="/lobby.php">← Lobby</a></p>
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
    <p><a href="/lobby.php">← Lobby</a></p>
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
    <p><a href="/lobby.php">← Lobby</a><?php if ($isHost): ?> · <a href="/modes/quiz/quiz.php?bank=1">Fragen-Bank</a><?php endif; ?></p>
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
<script src="/js/quiz.js?v=1"></script>
<?php require_once dirname(__DIR__, 2) . '/dev_panel_lib.php'; echo dev_panel(strtoupper($_GET['code'] ?? ''), $_SERVER['REQUEST_URI'] ?? '/'); ?>
</body>
</html>

<!-- Version 2.8 -->