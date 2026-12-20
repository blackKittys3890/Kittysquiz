<?php
// Version 1.0
// Nachrichten für Discord über den Bot: Blog-Einträge und umgesetzte Ideen (Updates).
// Die Webseite legt Einträge in kr_bot_nachrichten ab, der Bot holt sie über api/bot.php ab und übersetzt selbst.
require_once __DIR__ . '/db.php';

// Kanal-IDs (keine Geheimnisse). Die Übersetzung ins Englische macht der Bot.
const KR_BOT_KANAELE = [
    'blog'   => ['de' => '1573833985811812494', 'en' => '1583247136382910564'],
    'update' => ['de' => '1573833988043317268', 'en' => '1583247212958453820'],
];

function bot_nachricht_tabelle(): void
{
    static $fertig = false;
    if ($fertig) return;
    $fertig = true;
    db()->exec("CREATE TABLE IF NOT EXISTS kr_bot_nachrichten (
        id INT AUTO_INCREMENT PRIMARY KEY,
        quelle VARCHAR(60) NOT NULL UNIQUE,
        typ VARCHAR(10) NOT NULL,
        titel VARCHAR(255) NOT NULL,
        text TEXT NOT NULL,
        url VARCHAR(255) NULL,
        status VARCHAR(10) NOT NULL DEFAULT 'offen',
        versuche INT NOT NULL DEFAULT 0,
        letzter_fehler VARCHAR(255) NULL,
        erstellt DATETIME NOT NULL,
        KEY idx_status (status)
    ) DEFAULT CHARSET=utf8mb4");
}

// Eine Nachricht einreihen. Die Quelle (z. B. "blog:12") verhindert doppelte Einträge.
function bot_nachricht_einreihen(string $quelle, string $typ, string $titel, string $text, ?string $url = null): void
{
    if (!isset(KR_BOT_KANAELE[$typ])) return;
    bot_nachricht_tabelle();
    $text = mb_substr(trim($text), 0, 3500);
    db()->prepare("INSERT IGNORE INTO kr_bot_nachrichten (quelle, typ, titel, text, url, status, versuche, erstellt)
                   VALUES (?, ?, ?, ?, ?, 'offen', 0, NOW())")
        ->execute([$quelle, $typ, mb_substr($titel, 0, 250), $text, $url]);
}

// Alle bereits vorhandenen Blog-Einträge und umgesetzten Ideen einreihen (doppelt wird nichts)
function bot_nachrichten_nachholen(): int
{
    bot_nachricht_tabelle();
    $vorher = (int)db()->query('SELECT COUNT(*) FROM kr_bot_nachrichten')->fetchColumn();
    foreach (db()->query('SELECT id, title, body FROM kr_updates')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        bot_nachricht_einreihen('blog:' . $r['id'], 'blog', (string)$r['title'], (string)$r['body'], null);
    }
    foreach (db()->query("SELECT id, text FROM kr_ideas WHERE status = 'Abgeschlossen'")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        bot_nachricht_einreihen('idee:' . $r['id'], 'update', 'Idee umgesetzt', (string)$r['text'], null);
    }
    return (int)db()->query('SELECT COUNT(*) FROM kr_bot_nachrichten')->fetchColumn() - $vorher;
}
