<?php
declare(strict_types=1);

namespace App\Sales;

use App\Core\Ctx;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Response;
use App\Support\Logo;
use App\Support\RichText;
use App\Support\Settings;

/**
 * Dokumentvorlagen (E-040, Ausbau E-041): Gestaltung von Angeboten – vorbereitet für weitere Dokumentarten.
 *
 * Eine Vorlage speichert nur geprüfte Werte: Auswahllisten, Zahlen mit Grenzen, Farben als #rrggbb, Klartext
 * (Überschrift, Rücksendezeile) und formatierten Text aus dem gemeinsamen Editor (E-038), der über die Allowlist
 * von RichText bereinigt gespeichert und bei der Ausgabe erneut bereinigt wird. Farben, Größen, Schrift und
 * Logobreite gelangen über einen <style>-Block mit CSP-Nonce ins Dokument; die Werte werden dabei erneut geprüft.
 */
final class DocTemplates
{
    /** Dokumentarten: Schlüssel => [Bezeichnung, Standardüberschrift]. */
    public const KINDS = ['quote' => ['Angebote', 'Angebot']];

    public const LOGO_MODES = ['tenant' => 'Logo des Mandanten (aus den Einstellungen)', 'own' => 'Eigenes Logo nur für Dokumente', 'none' => 'Kein Logo'];
    public const LOGO_POSITIONS = ['left' => 'links', 'center' => 'mittig', 'right' => 'rechts'];
    public const FONTS = [
        'sans' => ['Serifenlos (Helvetica, Arial)', '"Helvetica Neue", Helvetica, Arial, "Liberation Sans", sans-serif'],
        'serif' => ['Mit Serifen (Georgia, Times)', 'Georgia, "Times New Roman", "Liberation Serif", serif'],
        'modern' => ['Modern (Segoe UI, Roboto)', '"Segoe UI", Roboto, "Noto Sans", "DejaVu Sans", sans-serif'],
    ];
    public const LOGO_WIDTH = [20, 90];     // mm
    public const FONT_SIZE = [9, 12];       // pt (Grundschrift)
    public const BLOCK_SIZE = [6, 28];      // pt je Bereich, halbe Punkte erlaubt
    /** Klartextfelder (eine Zeile) => Höchstlänge. */
    public const PLAIN = ['heading' => 60, 'return_line' => 190];
    /** Formatierte Textblöcke (Editor) => Höchstlänge des bereinigten HTML. */
    public const RICH = ['sender' => 4000, 'intro' => 20000, 'terms' => 20000, 'closing' => 20000, 'footer_1' => 4000, 'footer_2' => 4000, 'footer_3' => 4000];
    public const FLAGS = ['show_discount', 'show_tax'];

    /**
     * Bereiche mit eigener Farbe und Größe: Schlüssel => [Bezeichnung, CSS-Selektor, Standardfarbe (null = aus Akzentfarbe), Standardgröße (null = Grundschrift)].
     * Selektoren stehen fest im Code; aus Eingaben kommen nur geprüfte Farb- und Zahlenwerte.
     */
    public const BLOCKS = [
        'heading' => ['Überschrift', '.doc h1', null, 16],
        'meta' => ['Datum und Version', '.doc .meta', '#444444', 10],
        'sender' => ['Absender (Kopf)', '.doc .sender', '#444444', 9],
        'return_line' => ['Rücksendezeile', '.doc .return-line', '#444444', 7.5],
        'recipient' => ['Anschrift', '.doc .recipient', '#111111', null],
        'text' => ['Einleitung, Leistung, Schluss', '.doc .intro,.doc .scope,.doc .closing', '#111111', null],
        'table_head' => ['Tabellenkopf', '.doc thead th', '#111111', 10],
        'table' => ['Positionen', '.doc tbody th,.doc tbody td', '#111111', 10],
        'totals' => ['Summen', '.doc tfoot th,.doc tfoot td', '#111111', 10],
        'terms' => ['Bedingungen', '.doc .terms', '#111111', null],
        'footer' => ['Fußzeile', '.doc footer', '#444444', 8],
    ];

    /** Platzhalter je Dokumentart: name => Beschreibung (Anleitung: help/dokumentvorlagen.md). */
    public const PLACEHOLDERS = ['quote' => [
        'firma' => 'Name des Kundenunternehmens', 'ansprechpartner' => 'Vor- und Nachname der Ansprechperson',
        'nummer' => 'Angebotsnummer', 'titel' => 'Titel des Angebots', 'version' => 'Versionsnummer',
        'datum' => 'Datum der Version', 'gueltig_bis' => 'Gültig bis', 'summe_netto' => 'Nettobetrag',
        'summe_brutto' => 'Bruttobetrag (bei Positionen)', 'mandant' => 'Name deines Unternehmens',
        'zahlungsbedingung' => 'Zahlungsbedingung des Kunden (sonst Standard)', 'zahlungsziel' => 'Zahlungsziel in Tagen',
    ]];

    /** Grundwerte einer neuen Vorlage: aus den bisherigen Einstellungen „Angebotsdokumente“. */
    public static function defaults(Db $db, int $tid, string $kind = 'quote'): array
    {
        $s = fn(string $k) => Settings::get($db, $tid, $k);
        $rich = fn(string $t) => trim($t) === '' ? '' : RichText::fromInput($t)['html'];
        $cfg = [
            'logo_mode' => 'tenant', 'logo_position' => 'right', 'logo_width' => 45, 'accent' => '#1f2937', 'font' => 'sans', 'font_size' => 11,
            'heading' => self::KINDS[$kind][1] ?? 'Dokument', 'return_line' => '', 'sender' => $rich($s('doc_sender')),
            'intro' => '', 'closing' => '', 'terms' => $kind === 'quote' ? $rich($s('quote_terms')) : '',
            'footer_1' => $rich($s('doc_footer')), 'footer_2' => '', 'footer_3' => '', 'show_discount' => 1, 'show_tax' => 1,
        ];
        return $cfg + ['styles' => self::defaultStyles($cfg['accent'], (int)$cfg['font_size'])];
    }

    /** Standardfarben und -größen der Bereiche (Überschrift in Akzentfarbe, wenn gut lesbar). */
    public static function defaultStyles(string $accent, int $fontSize): array
    {
        $out = [];
        foreach (self::BLOCKS as $k => [, , $color, $size]) {
            $out[$k] = ['color' => $color ?? (self::contrast($accent) >= 4.5 ? $accent : '#111111'), 'size' => self::fmtSize((float)($size ?? $fontSize))];
        }
        return $out;
    }

    /**
     * Eingaben prüfen und als Konfiguration zurückgeben (422 bei ungültigen Werten).
     * Farben und Größen der Bereiche kommen als style_color[bereich] / style_size[bereich]; fehlt ein Wert, gilt der Standard.
     */
    public static function parse(array $in): array
    {
        $colors = is_array($in['style_color'] ?? null) ? $in['style_color'] : [];
        $sizes = is_array($in['style_size'] ?? null) ? $in['style_size'] : [];
        $in = array_map(static fn($v) => is_scalar($v) ? (string)$v : '', $in);
        $pick = static function (string $k, array $allowed) use ($in): string {
            $v = (string)($in[$k] ?? '');
            if (!isset($allowed[$v])) {
                throw new HttpException(422, 'Ungültige Auswahl.');
            }
            return $v;
        };
        $int = static function (string $k, array $range, string $label) use ($in): int {
            $v = trim((string)($in[$k] ?? ''));
            if (!preg_match('/^\d{1,3}$/', $v) || (int)$v < $range[0] || (int)$v > $range[1]) {
                throw new HttpException(422, "$label: bitte eine Zahl von {$range[0]} bis {$range[1]} angeben.");
            }
            return (int)$v;
        };
        $accent = self::color((string)($in['accent'] ?? ''), 'Akzentfarbe');
        $out = [
            'logo_mode' => $pick('logo_mode', self::LOGO_MODES), 'logo_position' => $pick('logo_position', self::LOGO_POSITIONS),
            'logo_width' => $int('logo_width', self::LOGO_WIDTH, 'Logobreite'), 'accent' => $accent,
            'font' => $pick('font', self::FONTS), 'font_size' => $int('font_size', self::FONT_SIZE, 'Schriftgröße'),
        ];
        foreach (self::PLAIN as $k => $max) {
            $v = trim(str_replace(["\r", "\n"], ' ', (string)($in[$k] ?? '')));
            if (mb_strlen($v) > $max) {
                throw new HttpException(422, "Text zu lang (höchstens $max Zeichen).");
            }
            $out[$k] = $v;
        }
        if ($out['heading'] === '') {
            throw new HttpException(422, 'Bitte eine Überschrift angeben, z. B. „Angebot“.');
        }
        foreach (self::RICH as $k => $max) {
            $v = trim((string)($in[$k] ?? ''));
            $html = $v === '' ? '' : RichText::fromInput($v)['html'];
            if (strlen($html) > $max) {
                throw new HttpException(422, 'Ein Textblock ist zu lang (höchstens ' . number_format($max, 0, ',', '.') . ' Zeichen mit Formatierung).');
            }
            $out[$k] = $html;
        }
        foreach (self::FLAGS as $k) {
            $out[$k] = ($in[$k] ?? '') === '1' ? 1 : 0;
        }
        $base = self::defaultStyles($accent, $out['font_size']);
        $out['styles'] = [];
        foreach (self::BLOCKS as $k => [$label]) {
            if ((isset($colors[$k]) && !is_string($colors[$k])) || (isset($sizes[$k]) && !is_string($sizes[$k]))) {
                throw new HttpException(422, "Ungültige Angabe für „{$label}“.");
            }
            $col = trim((string)($colors[$k] ?? '')) !== '' ? self::color($colors[$k], "Farbe „{$label}“") : $base[$k]['color'];
            $sz = trim((string)($sizes[$k] ?? '')) !== '' ? self::size($sizes[$k], "Größe „{$label}“") : $base[$k]['size'];
            $out['styles'][$k] = ['color' => $col, 'size' => $sz];
        }
        return $out;
    }

    private static function color(string $v, string $label): string
    {
        $v = strtolower(trim($v));
        if (!preg_match('/^#[0-9a-f]{6}$/', $v)) {
            throw new HttpException(422, "$label: bitte als #rrggbb angeben, z. B. #1f3a5f.");
        }
        return $v;
    }

    private static function size(string $v, string $label): string
    {
        $v = str_replace(',', '.', trim($v));
        if (!preg_match('/^\d{1,2}(\.[05])?$/', $v) || (float)$v < self::BLOCK_SIZE[0] || (float)$v > self::BLOCK_SIZE[1]) {
            throw new HttpException(422, "$label: bitte zwischen " . self::BLOCK_SIZE[0] . ' und ' . self::BLOCK_SIZE[1] . ' pt angeben (halbe Punkte erlaubt).');
        }
        return self::fmtSize((float)$v);
    }

    public static function fmtSize(float $v): string
    {
        $v = round($v * 2) / 2;
        return fmod($v, 1.0) === 0.0 ? (string)(int)$v : number_format($v, 1, '.', '');
    }

    /** Eingaben nach einem Fehler erneut ins Formular übernehmen (nur zur Anzeige, dort mit e() ausgegeben). */
    public static function redisplay(array $cfg, array $post): array
    {
        foreach ($cfg as $k => $_) {
            if (in_array($k, self::FLAGS, true)) {
                $cfg[$k] = ($post[$k] ?? '') === '1' ? 1 : 0;
            } elseif ($k !== 'styles' && isset($post[$k]) && is_string($post[$k])) {
                $cfg[$k] = $post[$k];
            }
        }
        foreach (self::BLOCKS as $k => $_) {
            foreach (['color' => 'style_color', 'size' => 'style_size'] as $f => $field) {
                if (isset($post[$field][$k]) && is_string($post[$field][$k])) {
                    $cfg['styles'][$k][$f] = $post[$field][$k];
                }
            }
        }
        return $cfg;
    }

    /** Gespeicherte Konfiguration (Array) in geprüfte Konfiguration überführen; Ungültiges fällt auf Grundwerte zurück. */
    public static function normalize(Db $db, int $tid, string $kind, array $saved): array
    {
        $base = self::defaults($db, $tid, $kind);
        $merged = array_intersect_key($saved, $base) + $base;
        // ältere Vorlagen ohne Bereiche: Farben/Größen aus Akzentfarbe und Grundschrift ableiten
        $styles = is_array($saved['styles'] ?? null) ? $saved['styles'] : [];
        $merged['style_color'] = array_map(fn($s) => is_array($s) ? (string)($s['color'] ?? '') : '', $styles);
        $merged['style_size'] = array_map(fn($s) => is_array($s) ? (string)($s['size'] ?? '') : '', $styles);
        unset($merged['styles']);
        try {
            return self::parse($merged);
        } catch (HttpException) {
            return $base;
        }
    }

    /** Gespeicherte Konfiguration einer Vorlagenzeile lesen. */
    public static function config(Db $db, int $tid, array $row): array
    {
        $saved = json_decode((string)$row['config'], true);
        return self::normalize($db, $tid, (string)$row['kind'], is_array($saved) ? $saved : []);
    }

    /**
     * Vorlage für ein Dokument: gewählte Vorlage, sonst Standardvorlage, sonst Grundwerte aus den Einstellungen.
     * @return array{id: ?int, name: string, logo_key: string, config: array, custom: bool}
     */
    public static function resolve(Db $db, int $tid, string $kind, ?int $templateId = null): array
    {
        $row = $templateId ? $db->one('SELECT * FROM document_templates WHERE tenant_id = ? AND kind = ? AND id = ?', [$tid, $kind, $templateId]) : null;
        $row ??= $db->one('SELECT * FROM document_templates WHERE tenant_id = ? AND kind = ? AND is_default = 1 ORDER BY id LIMIT 1', [$tid, $kind]);
        if (!$row) {
            return ['id' => null, 'name' => 'Grundeinstellung', 'logo_key' => '', 'config' => self::defaults($db, $tid, $kind), 'custom' => false];
        }
        return ['id' => (int)$row['id'], 'name' => (string)$row['name'], 'logo_key' => (string)$row['logo_key'], 'config' => self::config($db, $tid, $row), 'custom' => false];
    }

    /**
     * Vorlage eines Angebots: eigene Fassung am Angebot (doc_config), sonst gewählte bzw. Standardvorlage.
     * Das eigene Dokumentlogo kommt immer aus der Vorlage (fehlt es, gilt das Mandantenlogo).
     */
    public static function forQuote(Db $db, int $tid, array $q): array
    {
        $tpl = self::resolve($db, $tid, 'quote', !empty($q['template_id']) ? (int)$q['template_id'] : null);
        $saved = !empty($q['doc_config']) ? json_decode((string)$q['doc_config'], true) : null;
        if (!is_array($saved)) {
            return $tpl;
        }
        return ['custom' => true, 'config' => self::normalize($db, $tid, 'quote', $saved)] + $tpl;
    }

    /** @return array<int,string> id => Name der Vorlagen einer Art (Standard zuerst). */
    public static function options(Db $db, int $tid, string $kind): array
    {
        $out = [];
        foreach ($db->all('SELECT id, name, is_default FROM document_templates WHERE tenant_id = ? AND kind = ? ORDER BY is_default DESC, name', [$tid, $kind]) as $r) {
            $out[(int)$r['id']] = $r['name'] . ((int)$r['is_default'] ? ' (Standard)' : '');
        }
        return $out;
    }

    /** Platzhalter {{name}} durch Klartext ersetzen; unbekannte Platzhalter bleiben leer. */
    public static function fill(string $text, array $vars): string
    {
        return (string)preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', static fn($m) => (string)($vars[$m[1]] ?? ''), $text);
    }

    /** Formatierten Textblock ausgeben: erneut bereinigt, Platzhalterwerte escaped. Ältere Vorlagen mit reinem Text werden umgesetzt. */
    public static function rich(string $value, array $vars): string
    {
        if (trim($value) === '') {
            return '';
        }
        $html = RichText::looksLikeHtml($value) ? RichText::sanitize($value) : RichText::sanitize(RichText::fromText($value));
        return RichText::render($html, $vars);
    }

    /** Logo-URL je nach Einstellung der Vorlage (Mandantenlogo, eigenes Dokumentlogo, keins). */
    public static function logoUrl(Ctx $c, int $tid, array $tpl): ?string
    {
        return match ($tpl['config']['logo_mode']) {
            'tenant' => Logo::url($c, $tid),
            'own' => Logo::keyUrl($c, (string)$tpl['logo_key']) ?? ($tpl['custom'] ?? false ? Logo::url($c, $tid) : null),
            default => null,
        };
    }

    /** CSS für die Vorlage. Werte werden hier erneut streng geprüft, da sie in einen <style>-Block gelangen. */
    public static function css(array $cfg): string
    {
        $hex = static fn($v, string $d): string => is_string($v) && preg_match('/^#[0-9a-f]{6}$/', $v) ? $v : $d;
        $accent = $hex($cfg['accent'] ?? null, '#1f2937');
        $font = self::FONTS[$cfg['font'] ?? ''][1] ?? self::FONTS['sans'][1];
        $size = max(self::FONT_SIZE[0], min(self::FONT_SIZE[1], (int)($cfg['font_size'] ?? 11)));
        $width = max(self::LOGO_WIDTH[0], min(self::LOGO_WIDTH[1], (int)($cfg['logo_width'] ?? 45)));
        $base = self::defaultStyles($accent, $size);
        $css = ".doc{font-family:$font;font-size:{$size}pt}"
            . ".doc thead th{border-bottom:2px solid $accent}"
            . ".doc tfoot tr:last-child th,.doc tfoot tr:last-child td{border-top-color:$accent}"
            . ".doc footer{border-top:2px solid $accent}"
            . ".doc .doc-logo{width:{$width}mm}";
        foreach (self::BLOCKS as $k => [, $sel]) {
            $st = is_array($cfg['styles'][$k] ?? null) ? $cfg['styles'][$k] : [];
            $col = $hex($st['color'] ?? null, $base[$k]['color']);
            $sz = is_numeric($st['size'] ?? null) ? self::fmtSize(max(self::BLOCK_SIZE[0], min(self::BLOCK_SIZE[1], (float)$st['size']))) : $base[$k]['size'];
            $css .= "$sel{color:$col;font-size:{$sz}pt}";
        }
        return $css . '.doc h2{color:' . $hex($cfg['styles']['heading']['color'] ?? null, $base['heading']['color']) . '}';
    }

    /** Kontrastverhältnis einer Farbe zu Weiß. */
    public static function contrast(string $hex): float
    {
        if (!preg_match('/^#[0-9a-f]{6}$/i', $hex)) {
            return 21.0;
        }
        $l = 0.0;
        foreach ([0.2126, 0.7152, 0.0722] as $i => $w) {
            $v = hexdec(substr($hex, 1 + 2 * $i, 2)) / 255;
            $l += $w * ($v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4);
        }
        return 1.05 / ($l + 0.05);
    }

    /** Antwort eines Dokuments: Standard-CSP, nur zusätzlich der Style-Block mit Nonce; optional im eigenen Rahmen (Vorschau). */
    public static function secure(Response $r, string $nonce, bool $frameSelf = false): Response
    {
        $r->headers['Content-Security-Policy'] = "default-src 'self'; script-src 'self'; style-src 'self' 'nonce-$nonce'; img-src 'self' data:; font-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors "
            . ($frameSelf ? "'self'" : "'none'") . "; base-uri 'none'; object-src 'none'";
        return $r;
    }

    public static function nonce(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
    }
}
