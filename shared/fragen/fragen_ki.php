<?php
// Version 1.7
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/api_keys_lib.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once __DIR__ . '/fragen_tools.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$me = $user['id'];

$msg = '';
$katPrefill = trim((string)($_GET['kategorie'] ?? ''));
$draft = $_SESSION['ki_draft'] ?? null;   // { kategorie, fragen: [ {punkte, frage, antwort} ] }

// Anfrage an den gewählten KI-Anbieter mit dem Key des Kontos. Gibt eine Liste von Fragen zurück oder wirft eine Exception.
const KI_MIN_FRAGEN_PRO_KATEGORIE = 3;

// Server-Schlüssel aus config.php (KI_SERVER_KEYS = ['groq' => '...']), wenn ein Konto keinen eigenen Key hat
function ki_server_key(string $provider): string
{
    if (!defined('KI_SERVER_KEYS') || !is_array(KI_SERVER_KEYS)) return '';
    return (string)(KI_SERVER_KEYS[$provider] ?? '');
}

// Modi, für die die KI Fragen schreiben kann
const KI_MODI = ['quiz' => 'Quiz-Duell', 'punkte' => 'Punkte-Spielfeld', 'higher_lower' => 'Höher oder tiefer', 'aktivitaet' => 'Activity-Modus', 'eingestuhlt' => 'Eingeschult'];

// Was die KI je Modus liefern soll
const KI_MODUS_ANWEISUNG = [
    'quiz' => 'Modus Quiz-Duell: normale Quizfragen mit kurzer, eindeutiger Antwort.',
    'punkte' => 'Modus Punkte-Spielfeld: normale Quizfragen mit kurzer, eindeutiger Antwort. Höhere Punktwerte dürfen schwerer sein.',
    'aktivitaet' => 'Modus Activity: Die Antwort ist ein Begriff, den man zeichnen, pantomimisch darstellen oder beschreiben kann (ein Hauptwort oder kurzer Begriff, keine Sätze). Die Frage ist ein kurzer Hinweis zur Kategorie und darf den Begriff nicht nennen. Keine Begriffe, die man nur mit Schrift erklären kann.',
    'higher_lower' => 'Modus Höher oder tiefer: Die Frage ist der Name eines Motivs (z. B. ein Ort, Tier oder Bauwerk). Die Antwort ist eine einzelne ganze Zahl von 1 bis 1000 ohne Einheit, die man vergleichen kann (z. B. Einwohnerzahl oder Höhe in Metern). Die Punkte sind fest, daher immer 100 angeben.',
    'eingestuhlt' => 'Modus Eingeschult: Die Kategorie heißt genau „Kl. X · Fach“ (X ist eine Klassenstufe von 1 bis 13, z. B. „Kl. 5 · Mathe“). Die Fragen passen zum Schulstoff dieser Klasse. Nur die angegebenen Punktwerte verwenden.',
];

function ki_generate(string $kategorie, int $anzahl, array $punkte, string $stil, string $provider, string $apiKey, string $modus = 'quiz'): array
{
    if ($apiKey === '' || !ak_is_ki_provider($provider)) {
        throw new RuntimeException('Kein gültiger KI-Schlüssel gewählt. Trage deinen Key unter Profil → API-Schlüssel ein.');
    }
    $pkt = implode(', ', $punkte);
    $auto = trim($kategorie) === '';
    $system = 'Du schreibst Quizfragen auf Deutsch. Antworte ausschließlich mit gültigem JSON, ohne Erklärtext, ohne Markdown. '
        . KI_MODUS_ANWEISUNG[$modus] . ' '
        . ($auto
            ? 'Format: [{"kategorie": "...", "punkte": 100, "frage": "...", "antwort": "..."}, ...]. Wähle selbst passende, abwechslungsreiche Kategorien mit kurzen Namen (höchstens 40 Zeichen), das Feld "kategorie" ist Pflicht. '
            : 'Format: [{"punkte": 100, "frage": "...", "antwort": "..."}, ...]. ')
        . 'Antworten kurz und eindeutig.';
    $user = ($auto ? "Kategorie: frei wählen (passend zum Stil)\n" : "Kategorie: $kategorie\n")
        . "Modus: " . KI_MODI[$modus] . "\n"
        . "Anzahl Fragen: $anzahl\nPunktwerte (verteilen): $pkt\n"
        . ($stil !== '' ? "Stil/Hinweise: $stil\n" : '')
        . 'Die Fragen müssen faktisch korrekt sein. Keine Fragen mit mehreren richtigen Antworten.'
        . ($auto
            ? "\nJede Kategorie braucht mindestens " . KI_MIN_FRAGEN_PRO_KATEGORIE . " Fragen. Verteile die $anzahl Fragen daher auf höchstens "
              . intdiv($anzahl, KI_MIN_FRAGEN_PRO_KATEGORIE) . " Kategorien, lieber weniger Kategorien mit genug Fragen."
            : '');

    $text = ak_chat($provider, $apiKey, $system, $user);

    // JSON aus der Antwort herausziehen
    $start = strpos($text, '[');
    $end = strrpos($text, ']');
    if ($start === false || $end === false) {
        throw new RuntimeException('Die KI hat kein verwertbares JSON geliefert.');
    }
    $list = json_decode(substr($text, $start, $end - $start + 1), true);
    if (!is_array($list)) {
        throw new RuntimeException('Das JSON der KI ist ungültig.');
    }

    $out = [];
    foreach ($list as $item) {
        if (!isset($item['frage'], $item['antwort'])) continue;
        $antwort = trim((string)$item['antwort']);
        // Höher oder tiefer: Antwort muss eine Zahl von 1 bis 1000 sein, Punkte sind fest
        if ($modus === 'higher_lower' && (!ctype_digit($antwort) || (int)$antwort < 1 || (int)$antwort > 1000)) continue;
        $out[] = [
            'kategorie' => mb_substr(trim((string)($item['kategorie'] ?? '')) ?: $kategorie, 0, 100),
            'punkte' => $modus === 'higher_lower' ? 100 : (int)($item['punkte'] ?? 100),
            'frage'  => trim((string)$item['frage']),
            'antwort' => $antwort,
        ];
    }
    if ($auto) {
        // Kategorien mit zu wenigen Fragen entfernen
        $zaehl = array_count_values(array_column($out, 'kategorie'));
        $out = array_values(array_filter($out, fn($f) => $zaehl[$f['kategorie']] >= KI_MIN_FRAGEN_PRO_KATEGORIE));
        if (!$out) {
            throw new RuntimeException('Die KI hat keine Kategorie mit mindestens ' . KI_MIN_FRAGEN_PRO_KATEGORIE . ' Fragen geliefert. Bitte nochmal versuchen oder eine Kategorie angeben.');
        }
    }
    return $out;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'generate') {
        $kat = trim($_POST['kategorie'] ?? '');
        $anzahl = max(1, min(20, (int)($_POST['anzahl'] ?? 5)));
        $punkte = array_values(array_filter(array_map('intval', $_POST['punkte'] ?? []), fn($p) => $p >= 1 && $p <= 1000));
        $stil = trim($_POST['stil'] ?? '');
        $auto = isset($_POST['auto_kategorie']);
        $modus = (string)($_POST['modus'] ?? 'quiz');
        if (!isset(kr_modi_fuer_kategorien(KI_MODI)[$modus])) $modus = 'quiz';
        if ($auto) $kat = '';
        if ($auto && $anzahl < KI_MIN_FRAGEN_PRO_KATEGORIE) {
            $msg = 'Mit KI-Kategorien brauchst du mindestens ' . KI_MIN_FRAGEN_PRO_KATEGORIE . ' Fragen.';
        } elseif (!$auto && ($kat === '' || mb_strlen($kat) > 100)) {
            $msg = 'Bitte eine Kategorie angeben (1 bis 100 Zeichen) oder die KI Kategorien vorschlagen lassen.';
        } elseif (!$auto && $modus === 'eingestuhlt' && !preg_match('/^Kl\. ([1-9]|1[0-3]) · .+$/u', $kat)) {
            $msg = 'Beim Modus Eingeschult heißt die Kategorie „Kl. 5 · Mathe“ (Klasse 1 bis 13).';
        } elseif ($modus === 'higher_lower') {
            $punkte = [100];
        } elseif (!$punkte) {
            $msg = 'Bitte mindestens einen Punktwert wählen.';
        }
        if ($msg === '' && $punkte) {
            try {
                $prov = (string)($_POST['provider'] ?? '');
                // Eigener Key zuerst, sonst der Server-Schlüssel aus der config
                $key = ak_is_ki_provider($prov) ? (ak_get($me, $prov) ?: ki_server_key($prov)) : null;
                $fragen = ki_generate($kat, $anzahl, $punkte, $stil, $prov, (string)$key, $modus);
                $_SESSION['ki_draft'] = ['kategorie' => $kat !== '' ? $kat : 'Von der KI vorgeschlagen', 'modus' => $modus, 'fragen' => $fragen];
                $draft = $_SESSION['ki_draft'];
                $msg = count($fragen) ? '' : 'Die KI hat keine brauchbaren Fragen geliefert. Bitte nochmal versuchen.';
            } catch (Throwable $e) {
                $msg = $e->getMessage();
            }
        }
    }

    if ($action === 'save' && $draft) {
        $auswahl = array_map('intval', $_POST['ja'] ?? []);
        $records = [];
        foreach ($draft['fragen'] as $i => $f) {
            if (!in_array($i, $auswahl, true)) continue;
            $records[] = [
                'kategorie' => $f['kategorie'] ?? $draft['kategorie'],
                'punkte' => $f['punkte'],
                'frage' => $f['frage'],
                'antwort' => $f['antwort'],
                '_zeile' => $i + 1,
            ];
        }
        $modus = isset(KI_MODI[$draft['modus'] ?? '']) ? $draft['modus'] : 'quiz';
        $res = ft_save(db(), $me, $records, $modus);
        $msg = $res['added'] . ' Fragen gespeichert, ' . $res['skipped'] . ' schon vorhanden.'
            . ($res['errors'] ? ' Fehler: ' . implode(' ', $res['errors']) : '');
        unset($_SESSION['ki_draft']);
        $draft = null;
    }

    if ($action === 'verwerfen') {
        unset($_SESSION['ki_draft']);
        $draft = null;
    }
}
$kiProviders = [];
try {
    foreach (ak_overview($me) as $pid => $info) {
        if (ak_is_ki_provider($pid)) $kiProviders[$pid] = $info['hint'];
    }
} catch (Throwable $e) {
    $kiProviders = [];
}
// Anbieter mit Server-Schlüssel, auch wenn das Konto keinen eigenen hat
foreach (AK_PROVIDERS as $pid => $_info) {
    if (ak_is_ki_provider($pid) && !isset($kiProviders[$pid]) && ki_server_key($pid) !== '') {
        $kiProviders[$pid] = 'Server';
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>KI-Fragen – <?= APP_NAME ?></title>
    <style>
        body { font-family: system-ui, sans-serif; background: #1f1438; color: #f5f0ff; margin: 0; padding: 24px; }
        a { color: #7fe7d9; }
        .panel { background: rgba(255,255,255,.06); border-radius: 14px; padding: 18px; margin-bottom: 20px; max-width: 860px; }
        label { display: block; margin-top: 12px; font-size: 14px; }
        input[type=text], input[type=number], textarea { width: 100%; box-sizing: border-box; padding: 10px; margin-top: 6px; border: none; border-radius: 8px; background: #3b2a6b; color: #fff; font: inherit; }
        textarea { min-height: 60px; }
        button { margin-top: 14px; padding: 10px 16px; border: none; border-radius: 8px; background: #3ddbc4; color: #1f1438; font-weight: bold; cursor: pointer; }
        button.red { background: #ff3b5c; color: #fff; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 8px; border-bottom: 1px solid rgba(255,255,255,.1); text-align: left; vertical-align: top; }
        .msg { color: #7fe7d9; font-weight: bold; }
        .err { color: #ff8a8a; }
        .muted { opacity: .65; font-size: 14px; }
    </style>
</head>
<body>
    <p><a class="btn btn-ghost btn-small" href="/lobby.php">← Zur Lobby</a> · <a href="fragen_import.php">Datei hochladen</a> · <a href="fragen.php">Fragen verwalten</a></p>
    <h1>Fragen mit KI erstellen</h1>
    <?php if (!$kiProviders): ?>
        <p class="err">Du hast noch keinen KI-Schlüssel hinterlegt. <a href="/profile/api_keys.php">Jetzt unter Profil → API-Schlüssel eintragen</a>.</p>
    <?php endif; ?>

    <?php if ($msg): ?><p class="msg"><?= htmlspecialchars($msg) ?></p><?php endif; ?>

    <div class="panel">
        <form method="post">
            <input type="hidden" name="action" value="generate">
            <label>Spielmodus (für welchen Modus die Fragen sind)
                <select name="modus" style="width:100%;padding:10px;margin-top:6px;border:none;border-radius:8px;background:#3b2a6b;color:#fff;font:inherit">
                    <?php foreach (kr_modi_fuer_kategorien(KI_MODI) as $mid => $mlabel): ?>
                        <option value="<?= $mid ?>"><?= htmlspecialchars($mlabel) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>KI-Anbieter
                <select name="provider" <?= $kiProviders ? '' : 'disabled' ?> style="width:100%;padding:10px;margin-top:6px;border:none;border-radius:8px;background:#3b2a6b;color:#fff;font:inherit">
                    <?php foreach ($kiProviders as $pid => $hint): ?>
                        <option value="<?= htmlspecialchars($pid) ?>"><?= htmlspecialchars(AK_PROVIDERS[$pid]['label']) ?> <?= $hint === 'Server' ? '(Server-Schlüssel)' : '(•••• ' . htmlspecialchars($hint) . ')' ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Kategorie (Name)
                <input type="text" name="kategorie" maxlength="100" value="<?= htmlspecialchars(mb_substr($katPrefill, 0, 100)) ?>" placeholder="z. B. Geografie, Harry Potter, Tiere">
            </label>
            <label style="display:flex;align-items:center;gap:8px">
                <input type="checkbox" name="auto_kategorie" value="1" style="width:auto;margin:0">
                Die KI soll passende Kategorien selbst vorschlagen (Kategorie-Feld dann leer lassen)
            </label>
            <label>Anzahl Fragen (1 bis 20)
                <input type="number" name="anzahl" min="1" max="20" value="5">
            </label>
            <label>Punktwerte, die verteilt werden sollen</label>
            <div>
                <?php foreach ([100, 200, 300, 400, 500, 600, 1000] as $p): ?>
                    <label style="display:inline-block;margin-right:14px">
                        <input type="checkbox" name="punkte[]" value="<?= $p ?>" <?= in_array($p, [100, 200, 300]) ? 'checked' : '' ?>> <?= $p ?>
                    </label>
                <?php endforeach; ?>
            </div>
            <label>Stil oder Hinweise (optional)
                <textarea name="stil" placeholder="z. B. eher leicht, für 10-jährige, mit Schwerpunkt Deutschland"></textarea>
            </label>
            <button type="submit">Fragen generieren</button>
        </form>
        <p class="muted">Die KI erstellt einen Entwurf. Du entscheidest vorher, welche Fragen gespeichert werden.</p>
    </div>

    <?php if ($draft && $draft['fragen']): ?>
        <div class="panel">
            <h2>Entwurf für „<?= htmlspecialchars($draft['kategorie']) ?>“ <span class="muted">[<?= htmlspecialchars(KI_MODI[$draft['modus'] ?? 'quiz'] ?? 'Quiz-Duell') ?>]</span></h2>
            <form method="post">
                <input type="hidden" name="action" value="save">
                <table>
                    <tr><th></th><th>Kategorie</th><th>Punkte</th><th>Frage</th><th>Antwort</th></tr>
                    <?php foreach ($draft['fragen'] as $i => $f): ?>
                        <tr>
                            <td><input type="checkbox" name="ja[]" value="<?= $i ?>" checked></td>
                            <td><?= htmlspecialchars($f['kategorie'] ?? $draft['kategorie']) ?></td>
                            <td><?= (int)$f['punkte'] ?></td>
                            <td><?= htmlspecialchars($f['frage']) ?></td>
                            <td><?= htmlspecialchars($f['antwort']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
                <button type="submit">Ausgewählte speichern</button>
            </form>
            <form method="post">
                <input type="hidden" name="action" value="verwerfen">
                <button class="red" type="submit">Entwurf verwerfen</button>
            </form>
        </div>
    <?php endif; ?>
</body>
</html>
<!-- Version 1.5 -->