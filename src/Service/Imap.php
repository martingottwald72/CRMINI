<?php
declare(strict_types=1);

namespace App\Service;

/**
 * Schlanker IMAP-Client (RFC 3501) über Sockets, ohne PHP-Erweiterung imap (ab PHP 8.4 nicht mehr enthalten).
 * Nur was der Eingangskanal braucht: Anmelden, Ordner wählen, neue UIDs suchen, Nachricht lesen (ohne Gelesen-Markierung),
 * als gelesen markieren. Verschlüsselung: „ssl“ (implizit, Port 993) oder „starttls“ (Port 143), jeweils TLS ≥ 1.2
 * mit Zertifikatsprüfung. Unverschlüsselt („none“) nur zu 127.0.0.1/localhost (Tests, lokaler Mail-Fänger).
 */
final class Imap
{
    /** @var resource|null */
    private $fp = null;
    private int $seq = 0;

    public function __construct(private int $timeout = 15)
    {
    }

    public function connect(string $host, int $port, string $encryption, string $user, string $pass): void
    {
        $host = trim($host);
        if ($encryption === 'none' && !in_array(strtolower($host), ['127.0.0.1', 'localhost', '::1'], true)) {
            throw new \RuntimeException('Unverschlüsselte Verbindung ist nicht erlaubt.');
        }
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host,
            'crypto_method' => STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT]]);
        $scheme = $encryption === 'ssl' ? 'tls://' : 'tcp://';
        $fp = @stream_socket_client($scheme . $host . ':' . $port, $errno, $err, $this->timeout, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) {
            throw new \RuntimeException('Verbindung zum Postfach-Server fehlgeschlagen (' . $host . ':' . $port . ').');
        }
        stream_set_timeout($fp, $this->timeout);
        $this->fp = $fp;
        $greeting = $this->line();
        if (!str_starts_with($greeting, '* OK') && !str_starts_with($greeting, '* PREAUTH')) {
            throw new \RuntimeException('Unerwartete Begrüßung des Postfach-Servers.');
        }
        if ($encryption === 'starttls') {
            $this->command('STARTTLS');
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                throw new \RuntimeException('TLS-Aushandlung fehlgeschlagen.');
            }
        }
        try {
            $this->command(['LOGIN ', $this->astring($user), ' ', $this->astring($pass)]);
        } catch (\RuntimeException) {
            // Serverantwort nicht weitergeben (könnte Konto-Details enthalten)
            throw new \RuntimeException('Anmeldung am Postfach fehlgeschlagen. Benutzername und Passwort prüfen.');
        }
    }

    /** @return array{uidvalidity:int, uidnext:int, exists:int} */
    public function select(string $folder): array
    {
        $name = preg_match('/^[\x20-\x7E]*$/', $folder) ? $folder : mb_convert_encoding($folder, 'UTF7-IMAP', 'UTF-8');
        $lines = $this->command(['SELECT ', $this->astring($name)]);
        $r = ['uidvalidity' => 0, 'uidnext' => 0, 'exists' => 0];
        foreach ($lines as $l) {
            if (preg_match('/\[UIDVALIDITY (\d+)\]/i', $l, $m)) {
                $r['uidvalidity'] = (int)$m[1];
            }
            if (preg_match('/\[UIDNEXT (\d+)\]/i', $l, $m)) {
                $r['uidnext'] = (int)$m[1];
            }
            if (preg_match('/^\* (\d+) EXISTS/i', $l, $m)) {
                $r['exists'] = (int)$m[1];
            }
        }
        return $r;
    }

    /** @return list<int> aufsteigend; $criteria z. B. „UID 41:*“ oder „UNSEEN“ */
    public function search(string $criteria): array
    {
        $uids = [];
        foreach ($this->command('UID SEARCH ' . $criteria) as $l) {
            if (preg_match('/^\* SEARCH\s*(.*)$/i', $l, $m)) {
                foreach (preg_split('/\s+/', trim($m[1])) ?: [] as $u) {
                    if (ctype_digit($u)) {
                        $uids[] = (int)$u;
                    }
                }
            }
        }
        sort($uids);
        return array_values(array_unique($uids));
    }

    public function size(int $uid): ?int
    {
        foreach ($this->command("UID FETCH $uid (RFC822.SIZE)") as $l) {
            if (preg_match('/RFC822\.SIZE (\d+)/i', $l, $m)) {
                return (int)$m[1];
            }
        }
        return null;
    }

    /** Vollständige Nachricht; BODY.PEEK lässt den Gelesen-Status unverändert. */
    public function fetch(int $uid): ?string
    {
        foreach ($this->command("UID FETCH $uid (BODY.PEEK[])", true) as $l) {
            if (is_array($l)) {
                return $l[1];
            }
        }
        return null;
    }

    public function markSeen(int $uid): void
    {
        $this->command("UID STORE $uid +FLAGS.SILENT (\\Seen)");
    }

    public function logout(): void
    {
        if ($this->fp) {
            try {
                $this->command('LOGOUT');
            } catch (\Throwable) {
            }
            @fclose($this->fp);
            $this->fp = null;
        }
    }

    public function __destruct()
    {
        if ($this->fp) {
            @fclose($this->fp);
        }
    }

    /**
     * Sendet einen Befehl und liest bis zur getaggten Antwort.
     * @param string|list<string|array{literal:string}> $cmd Teile; ['literal' => …] wird als IMAP-Literal mit Fortsetzungsanfrage gesendet
     * @return list<string|array{0:string,1:string}> ungetaggte Zeilen; mit $literals Zeilen mit Literal als [Zeile, Literal]
     */
    private function command(string|array $cmd, bool $literals = false): array
    {
        $tag = 'C' . str_pad((string)++$this->seq, 4, '0', STR_PAD_LEFT);
        $parts = is_array($cmd) ? $cmd : [$cmd];
        $buf = "$tag ";
        foreach ($parts as $i => $p) {
            if (is_array($p)) {
                $this->write($buf . '{' . strlen($p['literal']) . "}\r\n");
                $cont = $this->line();
                if (!str_starts_with($cont, '+')) {
                    throw new \RuntimeException('IMAP-Befehl abgelehnt.');
                }
                $buf = $p['literal'];
            } else {
                $buf .= $p;
            }
        }
        $this->write($buf . "\r\n");
        $out = [];
        while (true) {
            $line = $this->line();
            if (str_starts_with($line, $tag . ' ')) {
                if (!preg_match('/^' . $tag . ' OK/i', $line)) {
                    throw new \RuntimeException('IMAP-Befehl abgelehnt.');
                }
                return $out;
            }
            // Literal {n}: n Bytes folgen, danach geht die Zeile weiter
            if (preg_match('/\{(\d+)\}$/', $line, $m)) {
                $data = $this->read((int)$m[1]);
                $rest = $this->line();
                $out[] = $literals ? [$line . $rest, $data] : $line . $rest;
                continue;
            }
            $out[] = $line;
        }
    }

    /** Zeichenkette als quoted string, bei Nicht-ASCII als Literal. */
    private function astring(string $s): string|array
    {
        if (preg_match('/^[\x20-\x7E]*$/', $s)) {
            return '"' . addcslashes($s, '"\\') . '"';
        }
        return ['literal' => $s];
    }

    private function write(string $data): void
    {
        if (!$this->fp) {
            throw new \RuntimeException('Keine Verbindung.');
        }
        $len = strlen($data);
        for ($done = 0; $done < $len;) {
            $n = @fwrite($this->fp, substr($data, $done));
            if ($n === false || $n === 0) {
                throw new \RuntimeException('Verbindung zum Postfach-Server abgebrochen.');
            }
            $done += $n;
        }
    }

    private function line(): string
    {
        $l = @fgets($this->fp, 65536);
        if ($l === false) {
            throw new \RuntimeException('Zeitüberschreitung oder Verbindungsabbruch beim Postfach-Server.');
        }
        return rtrim($l, "\r\n");
    }

    private function read(int $n): string
    {
        $buf = '';
        while (strlen($buf) < $n) {
            $chunk = @fread($this->fp, min(65536, $n - strlen($buf)));
            if ($chunk === false || ($chunk === '' && feof($this->fp))) {
                throw new \RuntimeException('Verbindungsabbruch beim Lesen einer Nachricht.');
            }
            if ($chunk === '' && (stream_get_meta_data($this->fp)['timed_out'] ?? false)) {
                throw new \RuntimeException('Zeitüberschreitung beim Lesen einer Nachricht.');
            }
            $buf .= $chunk;
        }
        return $buf;
    }
}
