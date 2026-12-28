<?php
// Version 1.0
// modes/quiz/quiz_lib.php – Hilfsfunktionen und Konstanten des Quiz-Duells (aus quiz.php ausgelagert, unverändert).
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
         LEFT JOIN kr_quiz_answers a ON a.room_id = p.room_id AND a.discord_id COLLATE utf8mb4_unicode_ci = p.discord_id COLLATE utf8mb4_unicode_ci
         WHERE p.room_id = ? AND p.discord_id <> ? AND p.last_seen > NOW() - INTERVAL 10 SECOND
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
// Version 1.0
