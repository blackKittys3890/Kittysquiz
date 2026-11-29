<?php
// Version 1.0
// Empfehlungen: Jeder angemeldete Nutzer hat einen Link mit Code (?ref=CODE).
// Wer den Geworbenen anmeldet und der mindestens 5 verschiedene Quiz gespielt hat, bekommt 7 Premium-Tage.
// Tabellen: siehe SQL-Hinweis unten.

const REFERRAL_TAGE = 7;
const REFERRAL_MIN_QUIZ = 5;

// Gibt den Empfehlungscode des Nutzers zurück und legt ihn bei Bedarf an.
function referral_code_for(string $userKey): string
{
    $st = db()->prepare('SELECT code FROM kr_referrals WHERE owner_key = ?');
    $st->execute([$userKey]);
    $code = (string)$st->fetchColumn();
    if ($code !== '') return $code;
    for ($i = 0; $i < 5; $i++) {
        $code = strtoupper(substr(bin2hex(random_bytes(6)), 0, 8));
        try {
            db()->prepare('INSERT INTO kr_referrals (code, owner_key) VALUES (?, ?)')->execute([$code, $userKey]);
            return $code;
        } catch (PDOException $e) {
            // Code schon vergeben: nochmal versuchen
        }
    }
    return '';
}

// Merkt sich den Empfehlungscode aus dem Link (nur gültige Codes).
function referral_capture(): void
{
    $code = strtoupper(trim((string)($_GET['ref'] ?? '')));
    if ($code === '' || !preg_match('/^[A-Z0-9]{8}$/', $code)) return;
    $st = db()->prepare('SELECT 1 FROM kr_referrals WHERE code = ?');
    $st->execute([$code]);
    if ($st->fetchColumn()) $_SESSION['ref'] = $code;
}

// Verknüpft den angemeldeten Nutzer mit dem Werbenden (einmal, keine Selbst-Empfehlung).
function referral_attach(string $referredKey): void
{
    $code = $_SESSION['ref'] ?? '';
    unset($_SESSION['ref']);
    if ($code === '') return;
    $st = db()->prepare('SELECT owner_key FROM kr_referrals WHERE code = ?');
    $st->execute([$code]);
    $referrer = (string)$st->fetchColumn();
    if ($referrer === '' || $referrer === $referredKey) return;
    db()->prepare('INSERT IGNORE INTO kr_referral_uses (referred_key, referrer_key) VALUES (?, ?)')
        ->execute([$referredKey, $referrer]);
}

// Prüft, ob ein Geworbener die Bedingung erfüllt, und schreibt dem Werbenden die Tage gut.
function referral_check(string $referredKey): void
{
    $st = db()->prepare('SELECT referrer_key FROM kr_referral_uses WHERE referred_key = ? AND credited_at IS NULL');
    $st->execute([$referredKey]);
    $referrer = (string)$st->fetchColumn();
    if ($referrer === '') return;
    $q = db()->prepare('SELECT COUNT(DISTINCT room_id) FROM kr_quiz_answers WHERE discord_id = ?');
    $q->execute([$referredKey]);
    if ((int)$q->fetchColumn() < REFERRAL_MIN_QUIZ) return;
    $pdo = db();
    $pdo->beginTransaction();
    // Nur wer die Zeile tatsächlich als erster gutschreibt, bekommt die Tage (kein Doppeln bei Parallelzugriff)
    $upd = $pdo->prepare('UPDATE kr_referral_uses SET credited_at = NOW() WHERE referred_key = ? AND credited_at IS NULL');
    $upd->execute([$referredKey]);
    if ($upd->rowCount() === 1) {
        premium_add_days($referrer, REFERRAL_TAGE);
    }
    $pdo->commit();
}

// Premium-Tage: addieren sich, die Zeit läuft ab dem späteren Wert (Ende oder jetzt)
function premium_add_days(string $userKey, int $tage): void
{
    db()->prepare('INSERT INTO kr_premium (user_key, premium_until) VALUES (?, NOW() + INTERVAL ? DAY)
                   ON DUPLICATE KEY UPDATE premium_until = GREATEST(premium_until, NOW()) + INTERVAL ? DAY')
        ->execute([$userKey, $tage, $tage]);
}

function premium_active(string $userKey): bool
{
    $st = db()->prepare('SELECT 1 FROM kr_premium WHERE user_key = ? AND premium_until > NOW()');
    $st->execute([$userKey]);
    return (bool)$st->fetchColumn();
}

// SQL (einmalig ausführen):
// CREATE TABLE kr_referrals (
//   code CHAR(8) NOT NULL PRIMARY KEY,
//   owner_key VARCHAR(190) NOT NULL UNIQUE
// ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
// CREATE TABLE kr_referral_uses (
//   referred_key VARCHAR(190) NOT NULL PRIMARY KEY,
//   referrer_key VARCHAR(190) NOT NULL,
//   created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
//   credited_at DATETIME NULL
// ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
// CREATE TABLE kr_premium (
//   user_key VARCHAR(190) NOT NULL PRIMARY KEY,
//   premium_until DATETIME NOT NULL
// ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
// Version 1.0
