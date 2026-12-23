<?php
// Version 1.1
// Zeigt TODO.md für Admins an. Für alle anderen gibt es eine 404-Seite, die Seite taucht in keiner Navigation auf.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

if (!auth_is_admin()) {
    http_response_code(404);
    exit('Nicht gefunden.');
}

$datei = __DIR__ . '/TODO.md';
$inhalt = is_file($datei) ? (string)file_get_contents($datei) : '';
$zeilen = explode("\n", $inhalt);

// Kleiner Umwandler für die Markdown-Listen in TODO.md
function todo_zeile(string $z): string {
    $e = htmlspecialchars($z, ENT_QUOTES, 'UTF-8');
    if (preg_match('/^(\s*)- \[( |x|~)\] (.*)$/u', $z, $m)) {
        $tiefe = strlen($m[1]) >= 2 ? ' style="margin-left:24px"' : '';
        $status = $m[2] === 'x' ? '✅' : ($m[2] === '~' ? '🟡' : '⬜');
        $text = htmlspecialchars($m[3], ENT_QUOTES, 'UTF-8');
        return "<li class=\"punkt\"$tiefe><span>$status</span> $text</li>";
    }
    if (preg_match('/^(\s*)- (.*)$/u', $z, $m)) {
        $tiefe = strlen($m[1]) >= 2 ? ' style="margin-left:24px"' : '';
        return "<li$tiefe>" . htmlspecialchars($m[2], ENT_QUOTES, 'UTF-8') . '</li>';
    }
    if (str_starts_with($z, '## ')) return '<h2>' . htmlspecialchars(substr($z, 3), ENT_QUOTES, 'UTF-8') . '</h2>';
    if (str_starts_with($z, '# ')) return '<h1>' . htmlspecialchars(substr($z, 2), ENT_QUOTES, 'UTF-8') . '</h1>';
    if (trim($z) === '') return '';
    return "<p>$e</p>";
}

$html = $inhalt === '' ? '<p>TODO.md wurde auf dem Server nicht gefunden. Bitte die Datei mit dem Deploy hochladen.</p>' : '';
$offen = false;
foreach ($zeilen as $z) {
    $istListe = (bool)preg_match('/^\s*- /u', $z);
    if ($istListe && !$offen) { $html .= '<ul>'; $offen = true; }
    if (!$istListe && $offen) { $html .= '</ul>'; $offen = false; }
    $html .= todo_zeile($z);
}
if ($offen) $html .= '</ul>';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <link rel="icon" href="/icon.ico">
    <meta charset="UTF-8">
    <meta name="robots" content="noindex, nofollow">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>TODO – KittysQuiz (intern)</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #1d1030; color: #f5f0ff; margin: 0; padding: 24px; line-height: 1.5; }
        .wrap { max-width: 860px; margin: 0 auto; }
        h1 { color: #ff9ad5; }
        h2 { color: #3ddbc4; margin-top: 28px; border-bottom: 1px solid rgba(255,255,255,.15); padding-bottom: 4px; }
        ul { list-style: none; padding-left: 0; }
        li { margin: 4px 0; }
        .punkt span { display: inline-block; width: 24px; }
        p { color: #cbbcf0; }
        a { color: #7fe7d9; }
    </style>
</head>
<body>
<div class="wrap">
    <p><a class="btn btn-ghost btn-small" href="/lobby.php">← Zur Lobby</a> · <small>Stand: Datei TODO.md</small></p>
    <?= $html ?>
</div>
</body>
</html>
