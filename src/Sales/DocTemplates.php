<?php
declare(strict_types=1);

namespace App\Sales;

use App\Core\Ctx;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Response;
use App\Support\Logo;
use App\Support\Settings;

/**
 * Dokumentvorlagen (E-038): Gestaltung von Angeboten – vorbereitet für weitere Dokumentarten (Rechnungen).
 *
 * Eine Vorlage speichert nur geprüfte Werte (Auswahllisten, Zahlen mit Grenzen, Farbe als #rrggbb, Klartext).
 * Texte werden bei der Ausgabe mit e() maskiert; Platzhalter {{name}} werden vorher durch Klartext ersetzt.
 * Farbe, Schrift und Logobreite gelangen über einen <style>-Block mit CSP-Nonce ins Dokument – nie über
 * Eingaben, die als CSS interpretiert werden könnten (Werte werden bei der Ausgabe erneut geprüft).
 */
final class DocTemplates
{
    /** Dokumentarten: Schlüssel => [Bezeichnung, Standardüberschrift]. Rechnungen folgen (eigener Thread). */
    public const KINDS = ['quote' => ['Angebote', 'Angebot']];

    public const LOGO_MODES = ['tenant' => 'Logo des Mandanten (aus den Einstellungen)', 'own' => 'Eigenes Logo nur für Dokumente', 'none' => 'Kein Logo'];
    public const LOGO_POSITIONS = ['left' => 'links', 'center' => 'mittig', 'right' => 'rechts'];
    public const FONTS = [
        'sans' => ['Serifenlos (Helvetica, Arial)', '"Helvetica Neue", Helvetica, Arial, "Liberation Sans", sans-serif'],
        'serif' => ['Mit Serifen (Georgia, Times)', 'Georgia, "Times New Roman", "Liberation Serif", serif'],
        'modern' => ['Modern (Segoe UI, Roboto)', '"Segoe UI", Roboto, "Noto Sans", "DejaVu Sans", sans-serif'],
    ];
    public const LOGO_WIDTH = [20, 90];     // mm
    public const FONT_SIZE = [9, 12];       // pt
    public const TEXTS = ['heading' => 60, 'return_line' => 190, 'sender' => 1000, 'intro' => 4000, 'closing' => 4000,
        'terms' => 4000, 'footer_1' => 600, 'footer_2' => 600, 'footer_3' => 600];
    public const FLAGS = ['show_discount', 'show_tax'];

    /** Platzhalter je Dokumentart: name => Beschreibung (Anleitung: help/dokumentvorlagen.md). */
    public const PLACEHOLDERS = ['quote' => [
        'firma' => 'Name des Kundenunternehmens', 'ansprechpartner' => 'Vor- und Nachname der Ansprechperson',
        'nummer' => 'Angebotsnummer', 'titel' => 'Titel des Angebots', 'version' => 'Versionsnummer',
        'datum' => 'Datum der Version', 'gueltig_bis' => 'Gültig bis', 'summe_netto' => 'Nettobetrag',
        'summe_brutto' => 'Bruttobetrag (bei Positionen)', 'mandant' => 'Name deines Unternehmens',
    ]];

    /** Grundwerte einer neuen Vorlage: aus den bisherigen Einstellungen „Angebotsdokumente“. */
    public static function defaults(Db $db, int $tid, string $kind = 'quote'): array
    {
        $s = fn(string $k) => Settings::get($db, $tid, $k);
        return [
            'logo_mode' => 'tenant', 'logo_position' => 'right', 'logo_width' => 45, 'accent' => '#1f2937', 'font' => 'sans', 'font_size' => 11,
            'heading' => self::KINDS[$kind][1] ?? 'Dokument', 'return_line' => '', 'sender' => $s('doc_sender'),
            'intro' => '', 'closing' => '', 'terms' => $kind === 'quote' ? $s('quote_terms') : '',
            'footer_1' => $s('doc_footer'), 'footer_2' => '', 'footer_3' => '', 'show_discount' => 1, 'show_tax' => 1,
        ];
    }

    /** Eingaben prüfen und als Konfiguration zurückgeben (422 bei ungültigen Werten). */
    public static function parse(array $in): array
    {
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
        $accent = strtolower(trim((string)($in['accent'] ?? '')));
        if (!preg_match('/^#[0-9a-f]{6}$/', $accent)) {
            throw new HttpException(422, 'Akzentfarbe: bitte als #rrggbb angeben, z. B. #1f3a5f.');
        }
        $out = [
            'logo_mode' => $pick('logo_mode', self::LOGO_MODES), 'logo_position' => $pick('logo_position', self::LOGO_POSITIONS),
            'logo_width' => $int('logo_width', self::LOGO_WIDTH, 'Logobreite'), 'accent' => $accent,
            'font' => $pick('font', self::FONTS), 'font_size' => $int('font_size', self::FONT_SIZE, 'Schriftgröße'),
        ];
        foreach (self::TEXTS as $k => $max) {
            $v = str_replace("\r\n", "\n", trim((string)($in[$k] ?? '')));
            if (mb_strlen($v) > $max) {
                throw new HttpException(422, "Text zu lang (höchstens $max Zeichen).");
            }
            $out[$k] = $v;
        }
        if ($out['heading'] === '') {
            throw new HttpException(422, 'Bitte eine Überschrift angeben, z. B. „Angebot“.');
        }
        foreach (self::FLAGS as $k) {
            $out[$k] = ($in[$k] ?? '') === '1' ? 1 : 0;
        }
        return $out;
    }

    /** Gespeicherte Konfiguration lesen; fehlende oder ungültige Werte fallen auf Grundwerte zurück. */
    public static function config(Db $db, int $tid, array $row): array
    {
        $base = self::defaults($db, $tid, (string)$row['kind']);
        $saved = json_decode((string)$row['config'], true);
        $merged = (is_array($saved) ? array_intersect_key($saved, $base) : []) + $base;
        try {
            return self::parse($merged);
        } catch (HttpException) {
            return $base;
        }
    }

    /**
     * Vorlage für ein Dokument: gewählte Vorlage, sonst Standardvorlage, sonst Grundwerte aus den Einstellungen.
     * @return array{id: ?int, name: string, logo_key: string, config: array}
     */
    public static function resolve(Db $db, int $tid, string $kind, ?int $templateId = null): array
    {
        $row = $templateId ? $db->one('SELECT * FROM document_templates WHERE tenant_id = ? AND kind = ? AND id = ?', [$tid, $kind, $templateId]) : null;
        $row ??= $db->one('SELECT * FROM document_templates WHERE tenant_id = ? AND kind = ? AND is_default = 1 ORDER BY id LIMIT 1', [$tid, $kind]);
        if (!$row) {
            return ['id' => null, 'name' => 'Grundeinstellung', 'logo_key' => '', 'config' => self::defaults($db, $tid, $kind)];
        }
        return ['id' => (int)$row['id'], 'name' => (string)$row['name'], 'logo_key' => (string)$row['logo_key'], 'config' => self::config($db, $tid, $row)];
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

    /** Logo-URL je nach Einstellung der Vorlage (Mandantenlogo, eigenes Dokumentlogo, keins). */
    public static function logoUrl(Ctx $c, int $tid, array $tpl): ?string
    {
        return match ($tpl['config']['logo_mode']) {
            'tenant' => Logo::url($c, $tid),
            'own' => Logo::keyUrl($c, (string)$tpl['logo_key']),
            default => null,
        };
    }

    /** CSS für die Vorlage. Werte werden hier erneut streng geprüft, da sie in einen <style>-Block gelangen. */
    public static function css(array $cfg): string
    {
        $accent = preg_match('/^#[0-9a-f]{6}$/', (string)($cfg['accent'] ?? '')) ? $cfg['accent'] : '#1f2937';
        $font = self::FONTS[$cfg['font'] ?? ''][1] ?? self::FONTS['sans'][1];
        $size = max(self::FONT_SIZE[0], min(self::FONT_SIZE[1], (int)($cfg['font_size'] ?? 11)));
        $width = max(self::LOGO_WIDTH[0], min(self::LOGO_WIDTH[1], (int)($cfg['logo_width'] ?? 45)));
        // Überschriften nur in der Akzentfarbe, wenn sie auf Weiß gut lesbar ist (WCAG AA, 4,5 : 1); sonst nur Linien
        $text = self::contrast($accent) >= 4.5 ? $accent : '#111111';
        return ".doc{font-family:$font;font-size:{$size}pt}"
            . ".doc h1,.doc h2{color:$text}"
            . ".doc thead th{border-bottom:2px solid $accent}"
            . ".doc tfoot tr:last-child th,.doc tfoot tr:last-child td{border-top-color:$accent}"
            . ".doc footer{border-top:2px solid $accent}"
            . ".doc .doc-logo{width:{$width}mm}";
    }

    /** Kontrastverhältnis einer Farbe zu Weiß. */
    public static function contrast(string $hex): float
    {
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
