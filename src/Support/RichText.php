<?php
declare(strict_types=1);

namespace App\Support;

/**
 * HTML des gemeinsamen Mail-Editors (E-038; Einzelmails, Ticketantworten, Angebotsversand, Newsletter):
 * Bereinigung über eine Allowlist, Textfassung, Platzhalter, E-Mail-Rahmen.
 * Die Ausgabe wird vollständig neu geschrieben (nie das Eingabe-HTML durchgereicht): nur erlaubte Elemente und Attribute,
 * alle Texte und Attributwerte escaped. Keine Skripte, Styles, Formulare, Ereignis-Attribute oder fremden Protokolle.
 */
final class RichText
{
    public const MAX_LENGTH = 200_000;
    /** Erlaubte Elemente → erlaubte Attribute. */
    private const ALLOWED = [
        'p' => [], 'br' => [], 'h1' => [], 'h2' => [], 'h3' => [], 'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 's' => [],
        'a' => ['href'], 'ul' => [], 'ol' => [], 'li' => [], 'blockquote' => [], 'hr' => [], 'img' => ['src', 'alt', 'width'],
    ];
    private const VOID = ['br', 'hr', 'img'];
    /** Elemente, die samt Inhalt entfallen. */
    private const DROP = ['script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'svg', 'math', 'template', 'noscript',
        'form', 'input', 'button', 'select', 'textarea', 'option', 'head', 'title', 'meta', 'link', 'base', 'video', 'audio', 'canvas', 'xml'];
    /** Eigene Bilder: /nl/bild/<Schlüssel> (öffentlich, nur Bilder von Newslettern). */
    public const IMAGE_PATH = '#^/nl/bild/([a-f0-9]{40})$#';
    public const VARS = ['first_name' => 'Vorname', 'last_name' => 'Nachname', 'company' => 'Firma', 'email' => 'E-Mail', 'tenant' => 'Absender (Mandant)'];

    /** @param bool $images Bilder zulassen (Newsletter); in persönlichen Mails entfallen sie. */
    public static function sanitize(string $html, bool $images = false): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }
        $html = mb_substr($html, 0, self::MAX_LENGTH);
        $doc = new \DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>' . $html . '</body></html>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $body = $doc->getElementsByTagName('body')->item(0);
        $out = $body ? self::children($body, $images) : '';
        $out = str_replace('<p></p>', '', $out);   // völlig leere Absätze (Browser erzeugen sie z. B. vor Listen)
        // leere Absätze am Ende entfernen
        return trim((string)preg_replace('#(<p>(<br>|\s|&nbsp;)*</p>\s*)+$#', '', $out));
    }

    private static function children(\DOMNode $n, bool $images): string
    {
        $s = '';
        foreach ($n->childNodes as $ch) {
            $s .= self::node($ch, $images);
        }
        return $s;
    }

    private static function node(\DOMNode $n, bool $images): string
    {
        if ($n instanceof \DOMText) {
            return htmlspecialchars($n->nodeValue ?? '', ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
        }
        if (!$n instanceof \DOMElement) {
            return '';   // Kommentare, Verarbeitungsanweisungen
        }
        $tag = strtolower($n->tagName);
        if (in_array($tag, self::DROP, true)) {
            return '';
        }
        if ($tag === 'div') {
            $tag = 'p';   // Absatztrenner mancher Browser
        }
        if ($tag === 'img' && !$images) {
            return '';
        }
        if (!isset(self::ALLOWED[$tag])) {
            return self::children($n, $images);   // unbekannt (span, font, table …): auspacken, Inhalt behalten
        }
        $attrs = '';
        foreach (self::ALLOWED[$tag] as $a) {
            if (!$n->hasAttribute($a)) {
                continue;
            }
            $v = trim($n->getAttribute($a));
            $v = match ($a) {
                'href' => self::safeHref($v),
                'src' => self::safeSrc($v),
                'width' => ctype_digit($v) && (int)$v > 0 ? (string)min(600, (int)$v) : null,
                default => mb_substr($v, 0, 190),
            };
            if ($v !== null) {
                $attrs .= ' ' . $a . '="' . htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8') . '"';
            }
        }
        if ($tag === 'img' && !str_contains($attrs, ' src=')) {
            return '';
        }
        if ($tag === 'a' && !str_contains($attrs, ' href=')) {
            return self::children($n, $images);
        }
        if (in_array($tag, self::VOID, true)) {
            return "<$tag$attrs>";
        }
        return "<$tag$attrs>" . self::children($n, $images) . "</$tag>";
    }

    public static function safeHref(string $v): ?string
    {
        // Platzhalter in Adressen sind nicht erlaubt (Empfängerdaten dürfen keine Linkziele bilden)
        if (str_contains($v, '{{') || preg_match('/[\x00-\x20]/', $v)) {
            return null;
        }
        return preg_match('#^(https?://[^\s"<>]+|mailto:[^\s"<>]+)$#i', $v) ? mb_substr($v, 0, 1000) : null;
    }

    public static function safeSrc(string $v): ?string
    {
        if (preg_match('#^https?://[^/]+(/nl/bild/[a-f0-9]{40})$#', $v, $m)) {
            $v = $m[1];   // eigene Bilder mit Basisadresse (z. B. aus der Vorschau kopiert) → relativ speichern
        }
        if (preg_match(self::IMAGE_PATH, $v)) {
            return $v;
        }
        return preg_match('#^https://[^\s"<>{}]+$#i', $v) ? mb_substr($v, 0, 1000) : null;
    }

    /** Schlüssel der im Text verwendeten eigenen Bilder (gehen nicht zusätzlich als Anhang mit). */
    public static function imageKeys(string $html): array
    {
        preg_match_all('#src="/nl/bild/([a-f0-9]{40})"#', $html, $m);
        return array_values(array_unique($m[1]));
    }

    /** Linkziele (http/https) aus dem bereinigten HTML – nur diese werden für die Klickzählung umgeleitet. */
    public static function urls(string $html): array
    {
        preg_match_all('#href="(https?://[^"]+)"#', $html, $m);
        return array_values(array_unique(array_map(fn($u) => html_entity_decode($u, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $m[1])));
    }

    /** Platzhalter einsetzen; Werte werden für HTML escaped. */
    public static function render(string $html, array $vars): string
    {
        return preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', fn($m) => htmlspecialchars((string)($vars[$m[1]] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8'), $html) ?? $html;
    }

    public static function renderText(string $text, array $vars): string
    {
        return preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', fn($m) => (string)($vars[$m[1]] ?? ''), $text) ?? $text;
    }

    /** Reiner Text (z. B. ohne JavaScript eingegeben oder ältere Einträge) → einfaches HTML mit Absätzen und klickbaren Links. */
    public static function fromText(string $text): string
    {
        $out = '';
        foreach (preg_split("/\n{2,}/", str_replace("\r", '', trim($text))) ?: [] as $para) {
            if (trim($para) === '') {
                continue;
            }
            $h = htmlspecialchars($para, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
            $h = preg_replace('#https?://[^\s<>"\']+#', '<a href="$0">$0</a>', $h) ?? $h;
            $out .= '<p>' . str_replace("\n", '<br>', $h) . '</p>';
        }
        return $out;
    }

    /** Sieht der Eingang nach HTML aus (Editor) oder nach reinem Text (Formular ohne JavaScript)? */
    public static function looksLikeHtml(string $s): bool
    {
        return (bool)preg_match('#<(p|br|div|strong|b|em|i|u|s|ul|ol|li|a|h[1-3]|blockquote|hr|span|img)\b#i', $s);
    }

    /**
     * Eingabe aus dem Editor-Feld: bereinigtes HTML und Textfassung. Ohne JavaScript kommt reiner Text an – der wird umgesetzt.
     * @return array{html:string, text:string}
     */
    public static function fromInput(string $raw, bool $images = false): array
    {
        $html = self::looksLikeHtml($raw) ? self::sanitize($raw, $images) : self::sanitize(self::fromText($raw), $images);
        return ['html' => $html, 'text' => $html === '' ? '' : self::toText($html)];
    }

    /** Textfassung (multipart/alternative) aus bereinigtem HTML. */
    public static function toText(string $html): string
    {
        $doc = new \DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>' . $html . '</body></html>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $body = $doc->getElementsByTagName('body')->item(0);
        $t = $body ? self::textOf($body) : '';
        $t = preg_replace("/[ \t]+\n/", "\n", $t) ?? $t;
        $t = preg_replace("/\n{3,}/", "\n\n", $t) ?? $t;
        return trim($t);
    }

    private static function textOf(\DOMNode $n): string
    {
        $s = '';
        foreach ($n->childNodes as $ch) {
            if ($ch instanceof \DOMText) {
                $s .= preg_replace('/\s+/u', ' ', $ch->nodeValue ?? '');
                continue;
            }
            if (!$ch instanceof \DOMElement) {
                continue;
            }
            $tag = strtolower($ch->tagName);
            $inner = self::textOf($ch);
            $s .= match ($tag) {
                'br' => "\n",
                'hr' => "\n----------\n",
                'p', 'blockquote' => "\n" . trim($inner) . "\n\n",
                'h1', 'h2', 'h3' => "\n" . mb_strtoupper(trim($inner)) . "\n\n",
                'li' => '• ' . trim($inner) . "\n",
                'ul', 'ol' => "\n" . $inner . "\n",
                'a' => (function () use ($ch, $inner) {
                    $href = $ch->getAttribute('href');
                    $label = trim($inner);
                    return $label === '' || $label === $href || 'mailto:' . $label === $href ? $href : "$label ($href)";
                })(),
                'img' => $ch->getAttribute('alt') !== '' ? '[' . $ch->getAttribute('alt') . ']' : '',
                default => $inner,
            };
        }
        return $s;
    }

    /** Schlichtes E-Mail-Dokument für persönliche Nachrichten (keine Rahmen, nur Schrift und Abstände inline). */
    public static function simpleDocument(string $inner): string
    {
        $inner = strtr($inner, [
            '<p>' => '<p style="margin:0 0 12px">',
            '<blockquote>' => '<blockquote style="margin:0 0 12px;padding:2px 0 2px 12px;border-left:3px solid #c7cdd6;color:#475467">',
            '<ul>' => '<ul style="margin:0 0 12px;padding-left:22px">', '<ol>' => '<ol style="margin:0 0 12px;padding-left:22px">',
            '<h2>' => '<h2 style="font-size:19px;margin:16px 0 8px">', '<h3>' => '<h3 style="font-size:16px;margin:14px 0 6px">',
        ]);
        return '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"></head>'
            . '<body style="margin:0;padding:12px;font-family:-apple-system,Segoe UI,Helvetica,Arial,sans-serif;font-size:15px;line-height:1.5;color:#1d2939">'
            . $inner . '</body></html>';
    }

    /** Vollständiges E-Mail-Dokument (Tabellenrahmen, Inline-Styles für Mailprogramme). */
    public static function document(string $inner, string $title, string $preheader = '', string $sender = ''): string
    {
        $h = static fn(string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
        $inner = strtr($inner, [
            '<h1>' => '<h1 style="font-size:26px;line-height:1.25;margin:0 0 16px">',
            '<h2>' => '<h2 style="font-size:21px;line-height:1.3;margin:24px 0 12px">',
            '<h3>' => '<h3 style="font-size:17px;line-height:1.35;margin:20px 0 8px">',
            '<p>' => '<p style="margin:0 0 14px">',
            '<blockquote>' => '<blockquote style="margin:0 0 14px;padding:4px 0 4px 14px;border-left:3px solid #c7cdd6;color:#475467">',
            '<hr>' => '<hr style="border:0;border-top:1px solid #e4e7ec;margin:24px 0">',
            '<ul>' => '<ul style="margin:0 0 14px;padding-left:22px">', '<ol>' => '<ol style="margin:0 0 14px;padding-left:22px">',
            '<a href=' => '<a style="color:#2563eb" href=',
            '<img ' => '<img style="max-width:100%;height:auto;border:0;display:block;margin:0 0 14px" ',
        ]);
        return '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $h($title) . '</title></head>'
            . '<body style="margin:0;padding:0;background:#f2f4f7">'
            . ($preheader !== '' ? '<div style="display:none;max-height:0;overflow:hidden;opacity:0">' . $h($preheader) . '</div>' : '')
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f2f4f7"><tr><td align="center" style="padding:24px 12px">'
            . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;background:#ffffff;border-radius:8px">'
            . '<tr><td style="padding:32px 32px 16px;font-family:-apple-system,Segoe UI,Helvetica,Arial,sans-serif;font-size:16px;line-height:1.55;color:#1d2939">'
            . $inner . '<!--appendix-->'
            . '</td></tr><tr><td style="padding:0 32px 28px;font-family:-apple-system,Segoe UI,Helvetica,Arial,sans-serif;font-size:12px;line-height:1.5;color:#667085">'
            . ($sender !== '' ? $h($sender) : '') . '<!--footer--></td></tr></table></td></tr></table></body></html>';
    }
}
