<?php
// Minimaler IMAP-Testserver (nur Tests): php fake_imap.php <state.json>
// Zustand: {"user":"…","pass":"…","uidvalidity":7,"messages":{"<uid>":"<raw>"},"seen":[]}; wird bei jeder Verbindung neu gelesen.
declare(strict_types=1);
$stateFile = $argv[1];
$srv = stream_socket_server('tcp://127.0.0.1:0', $errno, $err);
if (!$srv) {
    fwrite(STDERR, "listen failed\n");
    exit(1);
}
fwrite(STDOUT, explode(':', stream_socket_get_name($srv, false))[1] . "\n");
fflush(STDOUT);
while ($conn = @stream_socket_accept($srv, 120)) {
    $st = json_decode((string)file_get_contents($stateFile), true);
    $msgs = $st['messages'];
    ksort($msgs);
    $send = static function (string $s) use ($conn) { fwrite($conn, $s); };
    $send("* OK fake IMAP ready\r\n");
    while (($line = fgets($conn)) !== false) {
        $line = rtrim($line, "\r\n");
        // Literal im Befehl ({n}) einsammeln
        while (preg_match('/\{(\d+)\}$/', $line, $m)) {
            $send("+ go ahead\r\n");
            $lit = fread($conn, (int)$m[1]);
            $line = substr($line, 0, -strlen($m[0])) . '"' . $lit . '"' . rtrim((string)fgets($conn), "\r\n");
        }
        [$tag, $rest] = array_pad(explode(' ', $line, 2), 2, '');
        $cmd = strtoupper(explode(' ', $rest)[0]);
        if ($cmd === 'LOGIN') {
            preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/', $rest, $a);
            $u = stripcslashes($a[1][0] ?? '');
            $p = stripcslashes($a[1][1] ?? '');
            $send($u === $st['user'] && $p === $st['pass'] ? "$tag OK LOGIN done\r\n" : "$tag NO [AUTHENTICATIONFAILED] bad\r\n");
        } elseif ($cmd === 'SELECT') {
            $uids = array_map('intval', array_keys($msgs));
            $next = ($uids ? max($uids) : 0) + 1;
            $send('* ' . count($msgs) . " EXISTS\r\n* OK [UIDVALIDITY {$st['uidvalidity']}] ok\r\n* OK [UIDNEXT $next] ok\r\n$tag OK [READ-WRITE] SELECT done\r\n");
        } elseif (preg_match('/^UID SEARCH (.*)$/i', $rest, $m)) {
            $uids = array_map('intval', array_keys($msgs));
            $crit = strtoupper(trim($m[1]));
            if (preg_match('/^UID (\d+):\*$/', $crit, $mm)) {
                $res = array_filter($uids, fn($u) => $u >= (int)$mm[1]);
                if (!$res && $uids) {
                    $res = [max($uids)];   // RFC 3501: „*“ ist die höchste UID
                }
            } elseif ($crit === 'UNSEEN') {
                $res = array_filter($uids, fn($u) => !in_array($u, $st['seen'] ?? [], true));
            } else {
                $res = $uids;
            }
            $send('* SEARCH' . ($res ? ' ' . implode(' ', $res) : '') . "\r\n$tag OK SEARCH done\r\n");
        } elseif (preg_match('/^UID FETCH (\d+) \(RFC822\.SIZE\)$/i', $rest, $m)) {
            $raw = $msgs[$m[1]] ?? '';
            $send("* 1 FETCH (UID {$m[1]} RFC822.SIZE " . strlen($raw) . ")\r\n$tag OK FETCH done\r\n");
        } elseif (preg_match('/^UID FETCH (\d+) \(BODY\.PEEK\[\]\)$/i', $rest, $m)) {
            $raw = $msgs[$m[1]] ?? '';
            $send("* 1 FETCH (UID {$m[1]} BODY[] {" . strlen($raw) . "}\r\n" . $raw . ")\r\n$tag OK FETCH done\r\n");
        } elseif (preg_match('/^UID STORE (\d+) /i', $rest, $m)) {
            $cur = json_decode((string)file_get_contents($stateFile), true);
            $cur['seen'][] = (int)$m[1];
            file_put_contents($stateFile, json_encode($cur));
            $send("$tag OK STORE done\r\n");
        } elseif ($cmd === 'LOGOUT') {
            $send("* BYE bye\r\n$tag OK LOGOUT done\r\n");
            break;
        } else {
            $send("$tag BAD unknown\r\n");
        }
    }
    fclose($conn);
}
