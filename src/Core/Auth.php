<?php
declare(strict_types=1);

namespace App\Core;

/** Anmeldung, Passwort-Hashes, Ratenbegrenzung. */
final class Auth
{
    public const MIN_PASSWORD = 12;

    public function __construct(private Db $db)
    {
    }

    public static function hash(string $password): string
    {
        return password_hash($password, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT);
    }

    public static function passwordProblem(string $password, string $confirm): ?string
    {
        if (mb_strlen($password) < self::MIN_PASSWORD) {
            return 'Das Passwort muss mindestens ' . self::MIN_PASSWORD . ' Zeichen lang sein.';
        }
        if ($password !== $confirm) {
            return 'Die Passwörter stimmen nicht überein.';
        }
        return null;
    }

    /** @return array|null Nutzerzeile bei Erfolg. Antwortzeit unabhängig von Existenz des Kontos. */
    public function attempt(string $email, string $password, string $ip): ?array
    {
        $email = mb_strtolower(trim($email));
        if (!$this->hit('login:ip:' . $ip, 30, 900) || !$this->hit('login:email:' . hash('sha256', $email), 6, 900)) {
            throw new HttpException(429, 'Zu viele Anmeldeversuche. Bitte in 15 Minuten erneut versuchen.');
        }
        $user = $this->db->one('SELECT * FROM users WHERE email = ?', [$email]);
        $ok = password_verify($password, $user['password_hash'] ?? self::dummyHash());
        if (!$user || !$ok || $user['status'] !== 'active') {
            return null;
        }
        if (password_needs_rehash($user['password_hash'], defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT)) {
            $this->db->run('UPDATE users SET password_hash = ? WHERE id = ?', [self::hash($password), $user['id']]);
        }
        $this->db->run('UPDATE users SET last_login_at = ? WHERE id = ?', [utc_now(), $user['id']]);
        $this->clear('login:email:' . hash('sha256', $email));
        return $user;
    }

    /** Gültiger Hash für unbekannte Konten → gleiche Laufzeit wie bei echten Konten. */
    private static function dummyHash(): string
    {
        static $h = null;
        return $h ??= self::hash(random_token());
    }

    /** Fester Zeitfenster-Zähler in der DB (kein Redis nötig). */
    public function hit(string $bucket, int $max, int $window): bool
    {
        $now = time();
        $row = $this->db->one('SELECT window_start, hits FROM rate_limits WHERE bucket = ?', [$bucket]);
        if (!$row || $now - (int)$row['window_start'] >= $window) {
            $this->db->run('DELETE FROM rate_limits WHERE bucket = ?', [$bucket]);
            $this->db->run('INSERT INTO rate_limits (bucket, window_start, hits) VALUES (?, ?, 1)', [$bucket, $now]);
            return true;
        }
        $this->db->run('UPDATE rate_limits SET hits = hits + 1 WHERE bucket = ?', [$bucket]);
        return (int)$row['hits'] + 1 <= $max;
    }

    public function clear(string $bucket): void
    {
        $this->db->run('DELETE FROM rate_limits WHERE bucket = ?', [$bucket]);
    }

    /** Sperrt ein Konto und beendet alle Sitzungen (Epoch-Erhöhung). */
    public function lock(int $userId): void
    {
        $this->db->run("UPDATE users SET status = 'locked', session_epoch = session_epoch + 1, updated_at = ? WHERE id = ?", [utc_now(), $userId]);
    }
}
