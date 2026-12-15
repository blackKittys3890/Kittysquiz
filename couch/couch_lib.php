<?php
// Version 1.3
// Gemeinsame Hilfen für die Couch-Spiele: Namen aus der Adresse lesen und den Seitenrahmen ausgeben.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/seo_lib.php';

function couch_login(): void
{
    if (!($_SESSION['discord_user'] ?? null)) { header('Location: /index.php'); exit; }
}

// Namen aus ?n=Anna,Ben,... (höchstens $max). Ohne Namen: Spieler 1, Spieler 2, ...
function couch_namen(int $min, int $max): array
{
    $namen = array_slice(array_values(array_filter(array_map(
        fn($n) => mb_substr(trim($n), 0, 20), explode(',', (string)($_GET['n'] ?? ''))
    ))), 0, $max);
    while (count($namen) < $min) $namen[] = 'Spieler ' . (count($namen) + 1);
    return $namen;
}

function couch_kopf(string $titel, string $zusatzCss = ''): void
{
    ob_start();
    ks_pwa_head();
    $pwa = ob_get_clean();
    echo '<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<link rel="icon" href="/icon.ico" type="image/x-icon">' . $pwa
        . '<title>' . htmlspecialchars($titel) . ' – KittysQuiz</title><style>'
        . 'body{margin:0;padding:22px;min-height:100vh;font-family:system-ui,sans-serif;color:#fff;'
        . 'background:linear-gradient(160deg,#1d1b3a,#2c1046 60%,#14233b);text-align:center}'
        . 'a{color:#9ff0ff}'
        . '.card{max-width:480px;margin:24px auto;background:rgba(255,255,255,.07);border-radius:22px;padding:22px}'
        . 'button{padding:10px 18px;border:0;border-radius:999px;font-weight:700;font-size:15px;background:#ffd23f;color:#2a1b00;cursor:pointer;margin:4px}'
        . 'button:disabled{opacity:.4;cursor:default}'
        . '.info{font-size:18px;margin:10px 0;min-height:26px}'
        . $zusatzCss
        . '</style></head><body><div class="card">'
        . '<p><a href="/couch/index.php">← Couch-Spiele</a></p>'
        . '<h1>' . htmlspecialchars($titel) . '</h1>'
        . '<script src="/couch/erfolg.js"></script>';
}

function couch_fuss(): void
{
    echo '</div></body></html><!-- Version 1.0 -->';
}
