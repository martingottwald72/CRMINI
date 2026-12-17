<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Versand interner Systemnachrichten (Einladungen, Hinweise).
 * Transport "log" schreibt .eml-Dateien nach storage/mail (lokaler Mail-Fänger),
 * Transport "smtp" nutzt authentifiziertes SMTP mit STARTTLS/TLS ≥ 1.2.
 * Reservierte Beispiel-Domains werden nie zugestellt (Schutz der Demo-Daten).
 */
final class Mailer
{
    public const BLOCKED = '/@([a-z0-9-]+\.)*(example\.(com|org|net)|[a-z0-9-]+\.(test|example|invalid|localhost))$/i';

    public function __construct(private array $cfg)
    {
    }

    /**
     * @param array $opts headers: zusätzliche Kopfzeilen (z. B. List-Unsubscribe), attachments: [[name, mime, path], …]
     * @return array{accepted:bool, info:string} — "accepted" heißt: vom Server angenommen, nicht zugestellt.
     */
    public function send(string $to, string $subject, string $text, ?string $html = null, array $opts = []): array
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return ['accepted' => false, 'info' => 'ungültige Adresse'];
        }
        if (preg_match(self::BLOCKED, $to)) {
            return ['accepted' => false, 'info' => 'reservierte Beispieladresse – Versand unterbunden'];
        }
        $mail = $this->cfg['mail'];
        $msg = $this->build($mail['from'], $mail['from_name'], $to, $subject, $text, $html, $opts);
        return match ($mail['transport']) {
            'smtp' => $this->smtp($mail['smtp'], $mail['from'], $to, $msg),
            default => $this->log($to, $msg),
        };
    }

    private function build(string $from, string $fromName, string $to, string $subject, string $text, ?string $html = null, array $opts = []): string
    {
        $enc = static fn(string $s) => '=?UTF-8?B?' . base64_encode($s) . '?=';
        $host = substr(strrchr($from, '@') ?: '@localhost', 1);
        $headers = [
            'Date: ' . gmdate('D, d M Y H:i:s') . ' +0000',
            'From: ' . $enc($fromName) . " <$from>",
            "To: <$to>",
            'Subject: ' . $enc($subject),
            'Message-ID: <' . bin2hex(random_bytes(12)) . "@$host>",
            'MIME-Version: 1.0',
            'Auto-Submitted: auto-generated',
        ];
        foreach ($opts['headers'] ?? [] as $hdr) {
            if (preg_match('/^[A-Za-z][A-Za-z0-9-]{1,60}: [^\r\n]{1,900}$/', (string)$hdr)) {   // keine Kopfzeilen-Injektion
                $headers[] = $hdr;
            }
        }
        $b64 = static fn(string $s) => chunk_split(base64_encode($s), 76, "\r\n");
        if ($html === null) {
            $part = "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . $b64($text);
        } else {
            // Text und HTML als Alternativen
            $alt = 'crmini-alt-' . bin2hex(random_bytes(12));
            $part = "Content-Type: multipart/alternative; boundary=\"$alt\"\r\n\r\n"
                . "--$alt\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . $b64($text)
                . "--$alt\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . $b64($html)
                . "--$alt--\r\n";
        }
        $files = array_values(array_filter($opts['attachments'] ?? [], fn($a) => is_file((string)($a[2] ?? ''))));
        if (!$files) {
            return implode("\r\n", $headers) . "\r\n" . $part;
        }
        // Anhänge: multipart/mixed um den Inhalt
        $mixed = 'crmini-mix-' . bin2hex(random_bytes(12));
        $headers[] = "Content-Type: multipart/mixed; boundary=\"$mixed\"";
        $out = implode("\r\n", $headers) . "\r\n\r\n--$mixed\r\n" . $part;
        foreach ($files as [$name, $mime, $path]) {
            $safe = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string)$name);
            $mime = preg_match('#^[a-z]+/[a-z0-9.+-]+$#', (string)$mime) ? $mime : 'application/octet-stream';
            $out .= "--$mixed\r\nContent-Type: $mime; name=\"$safe\"\r\nContent-Transfer-Encoding: base64\r\n"
                . "Content-Disposition: attachment; filename=\"$safe\"; filename*=UTF-8''" . rawurlencode((string)$name) . "\r\n\r\n"
                . $b64((string)file_get_contents($path));
        }
        return $out . "--$mixed--\r\n";
    }

    private function log(string $to, string $msg): array
    {
        $dir = $this->cfg['storage'] . '/mail';
        if (!is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $file = $dir . '/' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.eml';
        file_put_contents($file, $msg);
        return ['accepted' => true, 'info' => 'lokal gespeichert (Mail-Fänger)'];
    }

    private function smtp(array $s, string $from, string $to, string $msg): array
    {
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $s['host']]]);
        $implicit = ($s['encryption'] ?? '') === 'tls';
        $fp = @stream_socket_client(($implicit ? 'tls://' : 'tcp://') . $s['host'] . ':' . (int)$s['port'], $errno, $err, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) {
            return ['accepted' => false, 'info' => 'Verbindung fehlgeschlagen'];
        }
        stream_set_timeout($fp, 20);
        try {
            $this->expect($fp, 220);
            $this->cmd($fp, 'EHLO crmini', 250);
            if (!$implicit) {
                $this->cmd($fp, 'STARTTLS', 220);
                if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                    throw new \RuntimeException('TLS fehlgeschlagen');
                }
                $this->cmd($fp, 'EHLO crmini', 250);
            }
            $this->cmd($fp, 'AUTH LOGIN', 334);
            $this->cmd($fp, base64_encode($s['user']), 334);
            $this->cmd($fp, base64_encode($s['pass']), 235);
            $this->cmd($fp, "MAIL FROM:<$from>", 250);
            $this->cmd($fp, "RCPT TO:<$to>", 250);
            $this->cmd($fp, 'DATA', 354);
            $body = preg_replace('/^\./m', '..', $msg);
            $this->cmd($fp, $body . "\r\n.", 250);
            $this->cmd($fp, 'QUIT', 221);
            return ['accepted' => true, 'info' => 'vom Mailserver angenommen'];
        } catch (\RuntimeException $e) {
            return ['accepted' => false, 'info' => $e->getMessage()];
        } finally {
            fclose($fp);
        }
    }

    private function cmd($fp, string $line, int $code): void
    {
        fwrite($fp, $line . "\r\n");
        $this->expect($fp, $code);
    }

    private function expect($fp, int $code): void
    {
        $resp = '';
        while (($l = fgets($fp, 515)) !== false) {
            $resp .= $l;
            if (strlen($l) < 4 || $l[3] === ' ') {
                break;
            }
        }
        if ((int)substr($resp, 0, 3) !== $code) {
            // Keine Serverantwort ausgeben (könnte Konfigurationsdetails enthalten)
            throw new \RuntimeException('SMTP-Fehler (erwartet ' . $code . ', erhalten ' . substr($resp, 0, 3) . ')');
        }
    }
}
