<?php
// Version 1.1
// Löschanträge: Antrag anlegen, Einspruchsfrist, Löschung nach Fristende.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/invite/mail_helper.php';

const LOESCH_FRIST_TAGE = 30;

// Offener Antrag (Konto ist gesperrt), sonst null
function loeschung_offen(string $key): ?array
{
    $st = db()->prepare("SELECT * FROM kr_deletion_requests WHERE user_key = ? AND status = 'pending' ORDER BY id DESC LIMIT 1");
    $st->execute([$key]);
    $r = $st->fetch();
    return $r ?: null;
}

// Antrag anlegen und E-Mail mit Einspruchs-Link verschicken. Gibt null oder eine Fehlermeldung zurück.
function loeschung_antrag(string $key, string $email, string $name, string $grund, string $admin): ?string
{
    if (loeschung_offen($key)) return 'Für diesen Account läuft bereits ein Antrag.';
    $token = bin2hex(random_bytes(32));
    $now = date('Y-m-d H:i:s');
    $ends = date('Y-m-d H:i:s', strtotime('+' . LOESCH_FRIST_TAGE . ' days'));
    db()->prepare('INSERT INTO kr_deletion_requests (user_key, email, reason, token_hash, requested_by, created_at, ends_at)
                   VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$key, $email, $grund, hash('sha256', $token), $admin, $now, $ends]);

    $url = 'https://kittysquiz.app/loeschung/einspruch.php?t=' . $token;
    $text = "Hallo " . ($name !== '' ? $name : 'Spieler') . ",\n\n"
          . "wir haben die Löschung deines Kontos bei KittysRätsel beantragt.\n\n"
          . "Grund: $grund\n\n"
          . "Du kannst innerhalb von " . LOESCH_FRIST_TAGE . " Tagen Einspruch einlegen. Dein Konto ist bis dahin gesperrt.\n"
          . "Einspruch: $url\n\n"
          . "Legst du keinen Einspruch ein, wird dein Konto nach Ablauf der Frist am " . date('d.m.Y', strtotime($ends)) . " gelöscht.\n\n"
          . "Fragen? Über das Kontaktformular: https://kittysquiz.app/kontakt.php\n";
    if ($email === '') {
        // Ohne E-Mail: der Nutzer sieht den Hinweis beim nächsten Anmelden
        return null;
    }
    if (!send_app_mail($email, 'Löschantrag für dein KittysRätsel-Konto', $text)) {
        // Antrag bleibt bestehen, der Admin sieht den Fehler
        return 'Antrag gespeichert, aber die E-Mail konnte nicht verschickt werden.';
    }
    return null;
}

// Konto und alle eigenen Daten entfernen. Läuft in einer Transaktion.
function loeschung_loeschen(string $key): void
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM kr_friends WHERE user_a = ? OR user_b = ?')->execute([$key, $key]);
        $pdo->prepare('DELETE FROM kr_room_invites WHERE from_key = ? OR to_key = ?')->execute([$key, $key]);
        $pdo->prepare('DELETE FROM kr_room_players WHERE discord_id = ?')->execute([$key]);
        $pdo->prepare('DELETE FROM kr_api_keys WHERE user_key = ?')->execute([$key]);
        $pdo->prepare('DELETE FROM kr_emails WHERE user_key = ?')->execute([$key]);
        $pdo->prepare('DELETE FROM kr_profiles WHERE user_key = ?')->execute([$key]);
        if (str_starts_with($key, 'local_')) {
            $pdo->prepare('DELETE FROM kr_users WHERE id = ?')->execute([(int)substr($key, 6)]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}
// Version 1.1