<?php
// Version 1.2
// Developer-Modus: Testkonten und Umschalter für das Host-Menü.
// Nur für Developer und Admins; dev_panel() wird ausschließlich im Host-Menü ausgegeben.

function dev_real_key(): string
{
    // Während ein Testkonto aktiv ist, zählt das eigene Konto (dev_return)
    $r = $_SESSION['dev_return'] ?? $_SESSION['discord_user'] ?? null;
    return $r ? (string)$r['id'] : '';
}

function dev_is_dev(): bool
{
    $k = dev_real_key();
    if ($k === '') return false;
    $st = db()->prepare('SELECT 1 FROM kr_admins WHERE user_key = ?');
    $st->execute([$k]);
    if ($st->fetchColumn()) return true;
    $st = db()->prepare('SELECT 1 FROM kr_roles WHERE user_key = ? AND role = ?');
    $st->execute([$k, 'developer']);
    return (bool)$st->fetchColumn();
}

function dev_csrf(): string
{
    if (empty($_SESSION['dv_csrf'])) $_SESSION['dv_csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['dv_csrf'];
}

function dev_mode_on(): bool
{
    return dev_is_dev() && !empty($_SESSION['dev_mode']) && empty($_SESSION['dev_return']);
}

function dev_h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

// Testkonto, in dessen Namen der Host gerade handelt (Parameter as). Nur wenn der Developer-Modus an ist,
// der Nutzer Host dieses Raums ist und das Testkonto ihm gehört und im Raum sitzt. Sonst null.
function dev_act_as(string $code): ?string
{
    $as = (string)($_REQUEST['as'] ?? '');
    if ($as === '' || !dev_mode_on()) return null;
    $st = db()->prepare('SELECT r.id FROM kr_rooms r
        JOIN kr_test_users t ON t.owner_key = ? AND t.user_key = ?
        JOIN kr_room_players p ON p.room_id = r.id AND p.discord_id COLLATE utf8mb4_unicode_ci = t.user_key COLLATE utf8mb4_unicode_ci
        WHERE r.code = ? AND r.host_id = ?');
    $st->execute([dev_real_key(), $as, strtoupper($code), dev_real_key()]);
    return $st->fetchColumn() ? $as : null;
}

// Liste der eigenen Testkonten im Raum als JSON, für die Steuerung durch den Host
function dev_test_keys_json(string $code): string
{
    if (!dev_mode_on()) return '[]';
    $st = db()->prepare('SELECT t.user_key FROM kr_rooms r
        JOIN kr_test_users t ON t.owner_key COLLATE utf8mb4_unicode_ci = r.host_id COLLATE utf8mb4_unicode_ci
        JOIN kr_room_players p ON p.room_id = r.id AND p.discord_id COLLATE utf8mb4_unicode_ci = t.user_key COLLATE utf8mb4_unicode_ci
        WHERE r.code = ? AND r.host_id = ? ORDER BY t.id');
    $st->execute([strtoupper($code), dev_real_key()]);
    return json_encode($st->fetchAll(PDO::FETCH_COLUMN), JSON_UNESCAPED_UNICODE);
}

// Panel für eine Seite. $back ist die aktuelle URL, zu der nach der Aktion zurückgeleitet wird.
function dev_panel(string $code, string $back): string
{
    if (!dev_is_dev() || !empty($_SESSION['dev_return'])) return '';
    $csrf = dev_csrf();
    $on = dev_mode_on();
    $back = str_starts_with($back, '/') ? $back : '/lobby.php';

    $html = '<div id="devPanel" class="hm-dev-panel">';
    $html .= '<div class="hm-dev-toggle"><span>Dev-Modus</span>';
    $html .= '<form method="post" action="/dev_mode.php">'
        . '<input type="hidden" name="csrf" value="' . dev_h($csrf) . '">'
        . '<input type="hidden" name="back" value="' . dev_h($back) . '">'
        . '<input type="hidden" name="state" value="' . ($on ? 'off' : 'on') . '">'
        . '<button type="submit" class="' . ($on ? 'is-on' : '') . '">'
        . ($on ? 'Dev-Modus an' : 'Dev-Modus aus') . '</button></form></div>';

    if ($on) {
        $st = db()->prepare('SELECT id, user_key, display_name FROM kr_test_users WHERE owner_key = ? ORDER BY id');
        $st->execute([dev_real_key()]);
        $tests = $st->fetchAll();

        $r = db()->prepare('SELECT id, host_id FROM kr_rooms WHERE code = ?');
        $r->execute([$code]);
        $room = $r->fetch();
        $isHost = $room && (string)$room['host_id'] === dev_real_key();

        $html .= '<div class="hm-dev-list">';
        if (!$room) {
            $html .= '<div class="hm-dev-message">Kein Raum gefunden.</div>';
        } elseif (!$isHost) {
            $html .= '<div class="hm-dev-message">Nur der Host dieses Raums kann Testkonten hinzufügen.</div>';
        } elseif (!$tests) {
            $html .= '<div class="hm-dev-message">Noch keine Testkonten. Lege sie im Developer-Bereich an.</div>';
        } else {
            $in = db()->prepare('SELECT discord_id FROM kr_room_players WHERE room_id = ?');
            $in->execute([(int)$room['id']]);
            $inRoom = array_flip($in->fetchAll(PDO::FETCH_COLUMN));
            foreach ($tests as $t) {
                $drin = isset($inRoom[$t['user_key']]);
                $html .= '<div class="hm-dev-row">'
                    . '<span>' . dev_h((string)$t['display_name']) . ($drin ? ' ✓' : '') . '</span>'
                    . '<form method="post" action="/dev_room.php">'
                    . '<input type="hidden" name="csrf" value="' . dev_h($csrf) . '">'
                    . '<input type="hidden" name="code" value="' . dev_h($code) . '">'
                    . '<input type="hidden" name="back" value="' . dev_h($back) . '">'
                    . '<input type="hidden" name="id" value="' . (int)$t['id'] . '">'
                    . '<button type="submit" name="action" value="' . ($drin ? 'remove' : 'add') . '" class="' . ($drin ? 'is-remove' : '') . '">'
                    . ($drin ? 'Entfernen' : 'Hinzufügen') . '</button></form></div>';
            }
        }
        $html .= '</div>';
        if ($isHost) {
            $html .= '<script>window.DEV_TESTS = ' . dev_test_keys_json($code) . ';</script>';
        }
        if ($isHost && $tests) {
            // Herzschlag: hält die Testkonten im Raum sichtbar, solange diese Seite offen ist
            $html .= '<script>(function(){var c=' . json_encode($code) . ',k=' . json_encode($csrf) . ';'
                . 'function p(){fetch("/dev_room.php",{method:"POST",cache:"no-store",body:new URLSearchParams({csrf:k,code:c,action:"ping",back:"/"})}).catch(function(){});}'
                . 'p();setInterval(p,4000);})();</script>';
        }
    }
    $html .= '</div>';
    return $html;
}
