<?php
declare(strict_types=1);

namespace App\Service;

/**
 * Zerlegt eine E-Mail (RFC 5322 / MIME) ohne Erweiterungen: Kopfzeilen (RFC 2047), Mehrteiler, Base64/Quoted-Printable,
 * Zeichensätze, Anhänge (RFC 2231-Dateinamen). Liefert Klartext; HTML wird nur in Text umgewandelt, nie angezeigt.
 */
final class MailParser
{
    private const MAX_DEPTH = 8;
    private const MAX_PARTS = 60;

    /**
     * @return array{from:string, from_name:string, to:list<string>, cc:list<string>, reply_to:string, subject:string, message_id:string,
     *   in_reply_to:list<string>, references:list<string>, date:?string, text:string, attachments:list<array{name:string,mime:string,data:string,inline:bool}>,
     *   auto:bool, bounce:bool}
     */
    public static function parse(string $raw): array
    {
        [$head, $body] = self::split($raw);
        $h = self::headers($head);
        $out = ['text' => '', 'html' => '', 'attachments' => []];
        $parts = 0;
        self::walk($h, $body, $out, 0, $parts);
        $text = trim($out['text']) !== '' ? $out['text'] : self::htmlToText($out['html']);
        [$fromEmail, $fromName] = self::address(self::first($h, 'from'));
        $replyTo = self::address(self::first($h, 'reply-to'))[0];
        $auto = strtolower(trim(self::first($h, 'auto-submitted'))) !== '' && strtolower(trim(self::first($h, 'auto-submitted'))) !== 'no'
            || self::first($h, 'x-autoreply') !== '' || self::first($h, 'x-autorespond') !== ''
            || in_array(strtolower(trim(self::first($h, 'precedence'))), ['bulk', 'junk', 'list', 'auto_reply'], true)
            || self::first($h, 'list-id') !== '' || self::first($h, 'list-unsubscribe') !== '';
        $bounce = (bool)preg_match('/^(mailer-daemon|postmaster)@/i', $fromEmail) || self::first($h, 'return-path') === '<>';
        $date = strtotime(self::first($h, 'date'));
        return [
            'from' => $fromEmail, 'from_name' => $fromName, 'reply_to' => $replyTo,
            'to' => self::addressList(implode(',', $h['to'] ?? [])), 'cc' => self::addressList(implode(',', $h['cc'] ?? [])),
            'subject' => trim(self::decodeHeader(self::first($h, 'subject'))),
            'message_id' => self::ids(self::first($h, 'message-id'))[0] ?? '',
            'in_reply_to' => self::ids(self::first($h, 'in-reply-to')), 'references' => self::ids(self::first($h, 'references')),
            'date' => $date ? gmdate('Y-m-d H:i:s', $date) : null,
            'text' => self::normalize($text), 'attachments' => $out['attachments'], 'auto' => $auto, 'bounce' => $bounce,
        ];
    }

    /** Entfernt zitierte Vorgänger-Nachrichten und Signatur, damit der Verlauf nur das Neue enthält. */
    public static function stripQuoted(string $text): string
    {
        $lines = preg_split('/\R/u', $text) ?: [];
        $out = [];
        foreach ($lines as $i => $line) {
            $t = trim($line);
            if ($t === '--' || $line === '-- ') {
                break;   // Signatur bzw. eigener Fußtext („--“ + Link zum Ticketstatus)
            }
            if ( preg_match('/^-{2,}\s*(Original Message|Ursprüngliche Nachricht|Originalnachricht|Weitergeleitete Nachricht|Forwarded message)\s*-{2,}$/iu', $t)
                || preg_match('/^(Am|On|Le|El)\s.{4,200}\s(schrieb|wrote|a écrit|escribió)\s?.{0,120}:$/iu', $t)
                || (preg_match('/^(Von|From):\s/iu', $t) && isset($lines[$i + 1]) && preg_match('/^(Gesendet|Sent|Datum|Date|An|To):\s/iu', trim($lines[$i + 1])))
                || preg_match('/^_{20,}$/', $t)) {
                break;
            }
            $out[] = $line;
        }
        // nachlaufende Zitatzeilen („> …“) entfernen
        while ($out && (str_starts_with(ltrim(end($out)), '>') || trim(end($out)) === '')) {
            array_pop($out);
        }
        $clean = trim(implode("\n", $out));
        return $clean !== '' ? $clean : trim($text);
    }

    /** Betreff ohne „AW:/Re:/WG:“-Vorsilben. */
    public static function cleanSubject(string $s): string
    {
        $s = trim($s);
        while (preg_match('/^(re|aw|antw|wg|fw|fwd|sv|vs)\s*(\[\d+\])?\s*:\s*/iu', $s, $m)) {
            $s = trim(substr($s, strlen($m[0])));
        }
        return $s;
    }

    private static function split(string $raw): array
    {
        $raw = str_replace("\r\n", "\n", $raw);
        $pos = strpos($raw, "\n\n");
        if ($pos === false) {
            return [$raw, ''];
        }
        return [substr($raw, 0, $pos), substr($raw, $pos + 2)];
    }

    /** @return array<string, list<string>> Namen klein geschrieben, gefaltete Zeilen zusammengefügt */
    private static function headers(string $head): array
    {
        $head = preg_replace("/\n[ \t]+/", ' ', $head) ?? $head;
        $h = [];
        foreach (explode("\n", $head) as $line) {
            $p = strpos($line, ':');
            if ($p === false || $p === 0) {
                continue;
            }
            $h[strtolower(trim(substr($line, 0, $p)))][] = trim(substr($line, $p + 1));
        }
        return $h;
    }

    private static function first(array $h, string $name): string
    {
        return $h[$name][0] ?? '';
    }

    private static function walk(array $h, string $body, array &$out, int $depth, int &$parts): void
    {
        if ($depth > self::MAX_DEPTH || ++$parts > self::MAX_PARTS) {
            return;
        }
        [$type, $params] = self::param(self::first($h, 'content-type') ?: 'text/plain');
        [$disp, $dparams] = self::param(self::first($h, 'content-disposition'));
        if (str_starts_with($type, 'multipart/') && !empty($params['boundary'])) {
            $b = $params['boundary'];
            $chunks = preg_split('/^--' . preg_quote($b, '/') . '(--)?[ \t]*$/m', $body) ?: [];
            array_shift($chunks);                    // Präambel
            foreach ($chunks as $chunk) {
                if (trim($chunk) === '') {
                    continue;
                }
                [$ph, $pb] = self::split(ltrim($chunk, "\n"));
                $phh = self::headers($ph);
                if ($type === 'multipart/alternative' && $out['text'] !== '' && str_starts_with(self::param(self::first($phh, 'content-type'))[0], 'text/html')) {
                    continue;
                }
                self::walk($phh, preg_replace("/\n$/", '', $pb) ?? $pb, $out, $depth + 1, $parts);
            }
            return;
        }
        $data = self::decodeBody($body, strtolower(self::first($h, 'content-transfer-encoding')));
        $name = $dparams['filename'] ?? $params['name'] ?? '';
        $isAttachment = $disp === 'attachment' || !in_array($type, ['text/plain', 'text/html', ''], true);
        if ($isAttachment) {
            if ($type === 'message/rfc822' && $name === '') {
                $name = 'weitergeleitete-nachricht.eml';
            }
            if ($name === '') {
                $name = 'anhang';
            }
            $inline = $disp !== 'attachment' && str_starts_with($type, 'image/') && self::first($h, 'content-id') !== '';
            $out['attachments'][] = ['name' => self::decodeHeader($name), 'mime' => $type, 'data' => $data, 'inline' => $inline];
            return;
        }
        $charset = strtolower($params['charset'] ?? 'utf-8');
        $text = self::toUtf8($data, $charset);
        if ($type === 'text/html') {
            $out['html'] .= $text;
        } else {
            $out['text'] .= ($out['text'] !== '' ? "\n\n" : '') . $text;
        }
    }

    /** @return array{0:string, 1:array<string,string>} */
    private static function param(string $value): array
    {
        $segments = preg_split('/;(?=(?:[^"]*"[^"]*")*[^"]*$)/', $value) ?: [];
        $main = strtolower(trim((string)array_shift($segments)));
        $params = [];
        $continued = [];
        foreach ($segments as $s) {
            $eq = strpos($s, '=');
            if ($eq === false) {
                continue;
            }
            $k = strtolower(trim(substr($s, 0, $eq)));
            $v = trim(substr($s, $eq + 1));
            if (strlen($v) >= 2 && $v[0] === '"' && str_ends_with($v, '"')) {
                $v = stripcslashes(substr($v, 1, -1));
            }
            // RFC 2231: name*=UTF-8''… und name*0*=…
            if (preg_match('/^([a-z0-9_-]+)\*(\d+)?(\*)?$/', $k, $m)) {
                $continued[$m[1]][(int)($m[2] ?? 0)] = [$v, isset($m[3]) || !isset($m[2])];
                continue;
            }
            $params[$k] = $v;
        }
        foreach ($continued as $k => $pieces) {
            ksort($pieces);
            $charset = 'utf-8';
            $val = '';
            foreach ($pieces as $i => [$v, $enc]) {
                if ($enc && $i === array_key_first($pieces) && preg_match("/^([^']*)'[^']*'(.*)$/", $v, $m)) {
                    $charset = $m[1] !== '' ? strtolower($m[1]) : 'utf-8';
                    $v = $m[2];
                }
                $val .= $enc ? rawurldecode($v) : $v;
            }
            $params[$k] = self::toUtf8($val, $charset);
        }
        return [$main, $params];
    }

    private static function decodeBody(string $body, string $enc): string
    {
        return match ($enc) {
            'base64' => (string)base64_decode(preg_replace('/[^A-Za-z0-9+\/=]/', '', $body) ?? '', false),
            'quoted-printable' => quoted_printable_decode(str_replace("\n", "\r\n", $body)),
            default => $body,
        };
    }

    public static function toUtf8(string $s, string $charset): string
    {
        $charset = strtolower(trim($charset, " \"'"));
        if ($charset === '' || $charset === 'utf-8' || $charset === 'utf8' || $charset === 'us-ascii') {
            return mb_check_encoding($s, 'UTF-8') ? $s : mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
        }
        $map = ['iso-8859-1' => 'ISO-8859-1', 'latin1' => 'ISO-8859-1', 'iso-8859-15' => 'ISO-8859-15', 'windows-1252' => 'Windows-1252', 'cp1252' => 'Windows-1252'];
        $from = $map[$charset] ?? $charset;
        try {
            $r = @mb_convert_encoding($s, 'UTF-8', $from);
        } catch (\ValueError) {
            $r = @iconv($charset, 'UTF-8//IGNORE', $s);
        }
        return is_string($r) && $r !== '' ? $r : mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
    }

    public static function decodeHeader(string $s): string
    {
        if (!str_contains($s, '=?')) {
            return self::toUtf8($s, 'utf-8');
        }
        // Leerraum zwischen zwei kodierten Wörtern gehört nicht zum Text (RFC 2047 6.2)
        $s = preg_replace('/(\?=)\s+(=\?)/', '$1$2', $s) ?? $s;
        return (string)preg_replace_callback('/=\?([^?]+)\?([bBqQ])\?([^?]*)\?=/', static function ($m) {
            $data = strtoupper($m[2]) === 'B' ? (string)base64_decode($m[3]) : quoted_printable_decode(str_replace('_', ' ', $m[3]));
            return self::toUtf8($data, explode('*', $m[1])[0]);
        }, $s);
    }

    /** @return array{0:string, 1:string} Adresse (klein), Anzeigename */
    public static function address(string $value): array
    {
        $value = self::decodeHeader($value);
        if (preg_match('/^(.*)<([^<>@\s]+@[^<>\s]+)>/u', $value, $m)) {
            return [mb_strtolower(trim($m[2])), trim(trim($m[1]), "\" \t")];
        }
        if (preg_match('/([^\s<>"]+@[^\s<>"]+)/u', $value, $m)) {
            return [mb_strtolower(trim($m[1], '<>()')), ''];
        }
        return ['', ''];
    }

    /** @return list<string> */
    private static function addressList(string $value): array
    {
        preg_match_all('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', $value, $m);
        return array_values(array_unique(array_map('mb_strtolower', $m[0])));
    }

    /** @return list<string> Message-IDs ohne spitze Klammern */
    private static function ids(string $value): array
    {
        preg_match_all('/<([^<>\s]{3,250})>/', $value, $m);
        return $m[1];
    }

    public static function htmlToText(string $html): string
    {
        if ($html === '') {
            return '';
        }
        $html = preg_replace('#<(script|style|head)\b[^>]*>.*?</\1>#is', '', $html) ?? $html;
        $html = preg_replace('#<br\s*/?>#i', "\n", $html) ?? $html;
        $html = preg_replace('#</(p|div|tr|li|h[1-6]|blockquote)>#i', "\n", $html) ?? $html;
        $html = preg_replace('#<li\b[^>]*>#i', '- ', $html) ?? $html;
        return html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private static function normalize(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[^\S\n]+\n/u', "\n", $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;
        return trim($text);
    }
}
