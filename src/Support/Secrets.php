<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Verschlüsselung von Zugangsdaten in der Datenbank (Postfach-Passwörter, E-035).
 * AES-256-GCM, Schlüssel aus `secret_key` in app.local.php oder – wenn leer – aus storage/keys/secret.key
 * (wird beim ersten Gebrauch erzeugt, Rechte 0600, außerhalb des Webroots, nie im Release-Paket).
 * Gebunden an den Mandanten (zusätzliche Authentifizierungsdaten), damit ein kopierter Wert in einem anderen Mandanten nicht entschlüsselt.
 */
final class Secrets
{
    private const PREFIX = 'v1:';

    public function __construct(private string $key)
    {
    }

    public static function fromConfig(array $cfg): self
    {
        $configured = (string)($cfg['secret_key'] ?? '');
        if (strlen($configured) >= 32) {
            return new self(hash('sha256', $configured, true));
        }
        $dir = rtrim((string)$cfg['storage'], '/') . '/keys';
        $file = $dir . '/secret.key';
        if (!is_file($file)) {
            if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
                throw new \RuntimeException('Schlüsselablage nicht beschreibbar.');
            }
            $fp = @fopen($file, 'x');   // exklusiv anlegen: zwei gleichzeitige Aufrufe erzeugen keinen zweiten Schlüssel
            if ($fp) {
                fwrite($fp, base64_encode(random_bytes(32)));
                fclose($fp);
                @chmod($file, 0600);
            }
        }
        $raw = base64_decode(trim((string)@file_get_contents($file)), true);
        if ($raw === false || strlen($raw) !== 32) {
            throw new \RuntimeException('Schlüsseldatei ungültig.');
        }
        return new self($raw);
    }

    public function encrypt(string $plain, string $context): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $ct = openssl_encrypt($plain, 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, $iv, $tag, $context, 16);
        if ($ct === false) {
            throw new \RuntimeException('Verschlüsselung fehlgeschlagen.');
        }
        return self::PREFIX . base64_encode($iv . $tag . $ct);
    }

    /** null, wenn der Wert fehlt oder nicht (mehr) entschlüsselt werden kann (z. B. Schlüssel ersetzt). */
    public function decrypt(?string $stored, string $context): ?string
    {
        if ($stored === null || !str_starts_with($stored, self::PREFIX)) {
            return null;
        }
        $raw = base64_decode(substr($stored, strlen(self::PREFIX)), true);
        if ($raw === false || strlen($raw) < 29) {
            return null;
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), $context);
        return $plain === false ? null : $plain;
    }
}
