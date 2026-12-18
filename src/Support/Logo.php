<?php
declare(strict_types=1);

namespace App\Support;

use App\Core\Ctx;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Response;

/**
 * Eigenes Logo oben links (E-033): je Mandant in den Einstellungen, dazu ein Standardlogo der Plattform
 * für Seiten ohne Mandant (Anmeldung, Mandantenwahl, Fehlerseiten außerhalb eines Mandanten, Betreiberbereich).
 *
 * Dateien liegen außerhalb des Webroots unter storage/logos/<Zufallsschlüssel>.<Endung>. Der Schlüssel ist
 * nicht erratbar und ändert sich bei jedem Hochladen, daher darf /logo/{schlüssel} ohne Anmeldung und mit
 * langer Cache-Dauer ausgeliefert werden (ein Logo ist ohnehin auf der Anmeldeseite sichtbar).
 */
final class Logo
{
    public const MAX_BYTES = 1_000_000;
    public const TYPES = ['svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp'];
    private const MAGIC = ['png' => "\x89PNG", 'jpg' => "\xFF\xD8\xFF", 'jpeg' => "\xFF\xD8\xFF", 'gif' => 'GIF8', 'webp' => 'RIFF'];
    /** Aktiver Inhalt in SVG ist verboten (Skripte, Ereignis-Attribute, eingebettetes HTML, Entitäten, externe Verweise);
     * ein schlichter DOCTYPE (Illustrator-Export) bleibt erlaubt. */
    private const SVG_FORBIDDEN = '/<\s*script|<\s*foreignObject|<\s*iframe|<\s*embed|<\s*object|<!ENTITY|<!DOCTYPE[^>]*\[|\son[a-z]+\s*=|javascript\s*:|(?:xlink:)?href\s*=\s*["\']\s*(?!#|data:image\/(?:png|jpe?g|gif|webp);)/i';
    private const PLATFORM_FILE = 'platform.key';

    /**
     * URL des Logos oder null (→ Schriftzug „CRMini“). Mit Mandant nur dessen eigenes Logo – nie das Standardlogo,
     * damit Kunden eines Mandanten kein fremdes Logo sehen; ohne Mandant das Standardlogo der Plattform.
     */
    public static function url(Ctx $c, ?int $tenantId = null): ?string
    {
        $tenantId ??= $c->tenant ? (int)$c->tenant['id'] : self::lastTenant($c);
        $key = $tenantId ? Settings::get($c->db(), $tenantId, 'logo') : self::platformKey($c);
        return self::exists($c, $key) ? '/logo/' . str_replace('.', '-', $key) : null;
    }

    /** URL zu einem gespeicherten Schlüssel (z. B. eigenes Dokumentlogo einer Vorlage, E-040) oder null. */
    public static function keyUrl(Ctx $c, string $key): ?string
    {
        return self::exists($c, $key) ? '/logo/' . str_replace('.', '-', $key) : null;
    }

    /**
     * Angaben zur Logodatei für die Anzeige (E-041): Größe, Typ, Abmessungen in Pixeln (SVG: aus width/height bzw. viewBox).
     * @return array{bytes:int, type:string, width:?int, height:?int, vector:bool}|null
     */
    public static function info(Ctx $c, string $key): ?array
    {
        if (!self::exists($c, $key)) {
            return null;
        }
        $file = self::dir($c) . '/' . $key;
        $ext = pathinfo($key, PATHINFO_EXTENSION);
        [$w, $h] = [null, null];
        if ($ext === 'svg') {
            $head = (string)file_get_contents($file, false, null, 0, 4096);
            if (preg_match('/<svg\b[^>]*>/is', $head, $m)) {
                $num = fn(string $a) => preg_match('/\s' . $a . '\s*=\s*["\']\s*([\d.]+)\s*(px)?\s*["\']/i', $m[0], $x) ? (int)round((float)$x[1]) : null;
                [$w, $h] = [$num('width'), $num('height')];
                if ((!$w || !$h) && preg_match('/viewBox\s*=\s*["\']\s*[-\d.]+[\s,]+[-\d.]+[\s,]+([\d.]+)[\s,]+([\d.]+)/i', $m[0], $vb)) {
                    [$w, $h] = [(int)round((float)$vb[1]), (int)round((float)$vb[2])];
                }
            }
        } else {
            $size = @getimagesize($file);
            if ($size) {
                [$w, $h] = [(int)$size[0], (int)$size[1]];
            }
        }
        $types = ['svg' => 'SVG (Vektorgrafik)', 'png' => 'PNG', 'jpg' => 'JPEG', 'jpeg' => 'JPEG', 'gif' => 'GIF', 'webp' => 'WebP'];
        return ['bytes' => (int)filesize($file), 'type' => $types[$ext] ?? strtoupper($ext), 'width' => $w ?: null, 'height' => $h ?: null, 'vector' => $ext === 'svg'];
    }

    /** Datei zu einem nicht mehr genutzten Schlüssel löschen (z. B. ersetztes Dokumentlogo). */
    public static function discard(Ctx $c, string $key): void
    {
        self::delete($c, $key);
    }

    /** Fehlerseiten ohne Mandantenkontext: zuletzt genutzter Mandant der angemeldeten Person (nur mit aktiver Mitgliedschaft). */
    private static function lastTenant(Ctx $c): ?int
    {
        $slug = $c->user ? $c->session->get('last_tenant') : null;
        if (!is_string($slug) || $slug === '') {
            return null;
        }
        $id = $c->db()->value("SELECT t.id FROM tenants t JOIN memberships m ON m.tenant_id = t.id AND m.user_id = ? AND m.status = 'active' WHERE t.slug = ?",
            [(int)$c->user['id'], $slug]);
        return $id === null ? null : (int)$id;
    }

    public static function platformKey(Ctx $c): string
    {
        $f = self::dir($c) . '/' . self::PLATFORM_FILE;
        $key = is_file($f) ? trim((string)file_get_contents($f)) : '';
        return self::validKey($key) ? $key : '';
    }

    /** Hochladen und Schlüssel zurückgeben (prüft Größe, Endung, Dateisignatur und bei SVG aktiven Inhalt). */
    public static function store(Ctx $c, array $f): string
    {
        if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new HttpException(422, in_array($f['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? 'Das Logo ist zu groß (höchstens 1 MB).' : 'Bitte eine Logodatei auswählen.');
        }
        $tmp = (string)$f['tmp_name'];
        $trusted = is_uploaded_file($tmp) || (($c->app->cfg['env'] ?? '') === 'test' && !empty($f['_test']));
        if (!$trusted || !is_file($tmp)) {
            throw new HttpException(422, 'Upload ungültig.');
        }
        $size = (int)filesize($tmp);
        if ($size === 0 || $size > self::MAX_BYTES) {
            throw new HttpException(422, 'Das Logo ist leer oder größer als 1 MB.');
        }
        $ext = strtolower(pathinfo(Attachments::cleanName((string)$f['name']), PATHINFO_EXTENSION));
        if (!isset(self::TYPES[$ext])) {
            throw new HttpException(422, 'Bitte ein Logo als SVG, PNG, JPG, GIF oder WebP hochladen.');
        }
        $data = (string)file_get_contents($tmp);
        if ($ext === 'svg') {
            if (!preg_match('/<svg[\s>]/i', $data) || preg_match(self::SVG_FORBIDDEN, $data)) {
                throw new HttpException(422, 'Die SVG-Datei enthält Skripte, Verweise auf andere Dateien oder ist kein gültiges SVG. Bitte als reines Bild exportieren (z. B. „SVG 1.1“ ohne Skripte) oder als PNG hochladen.');
            }
        } elseif (!str_starts_with($data, self::MAGIC[$ext]) || ($ext === 'webp' && substr($data, 8, 4) !== 'WEBP') || @getimagesizefromstring($data) === false) {
            throw new HttpException(422, 'Der Dateiinhalt passt nicht zur Endung .' . $ext . '.');
        }
        $dir = self::dir($c);
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException('Logo-Ablage nicht beschreibbar');
        }
        $key = bin2hex(random_bytes(20)) . '.' . ($ext === 'jpeg' ? 'jpg' : $ext);
        if (file_put_contents("$dir/$key", $data) !== $size) {
            throw new \RuntimeException('Logo konnte nicht gespeichert werden');
        }
        @unlink($tmp);
        return $key;
    }

    /** Mandantenlogo setzen oder entfernen (leerer Schlüssel); alte Datei wird gelöscht. */
    public static function setTenant(Ctx $c, Db $db, int $tid, string $key): void
    {
        $old = Settings::get($db, $tid, 'logo');
        Settings::set($db, $tid, 'logo', $key);
        self::delete($c, $old);
    }

    public static function setPlatform(Ctx $c, string $key): void
    {
        $old = self::platformKey($c);
        $dir = self::dir($c);
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException('Logo-Ablage nicht beschreibbar');
        }
        file_put_contents($dir . '/' . self::PLATFORM_FILE, $key);
        self::delete($c, $old);
    }

    /** Auslieferung für GET /logo/{key}; Schlüssel in der URL mit „-“ statt „.“ vor der Endung. */
    public static function send(Ctx $c, string $urlKey): Response
    {
        $key = (string)preg_replace('/-([a-z]+)$/', '.$1', $urlKey);
        if (!self::validKey($key) || !self::exists($c, $key)) {
            throw new HttpException(404, 'Logo nicht gefunden.');
        }
        $ext = pathinfo($key, PATHINFO_EXTENSION);
        return new Response((string)file_get_contents(self::dir($c) . '/' . $key), 200, [
            'Content-Type' => self::TYPES[$ext],
            'X-Content-Type-Options' => 'nosniff',
            // SVG direkt aufgerufen: keine Skripte, keine Verweise nach außen
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src data:; sandbox",
            'Content-Disposition' => 'inline; filename="logo.' . $ext . '"',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }

    /** Rasterlogo des Mandanten als Bytes für Rechnungs-PDFs (E-039); SVG kann der PDF-Schreiber nicht einbetten → null. */
    public static function bytes(array $cfg, Db $db, int $tenantId): ?string
    {
        $key = Settings::get($db, $tenantId, 'logo');
        $file = rtrim($cfg['storage'], '/') . '/logos/' . $key;
        if (!self::validKey($key) || str_ends_with($key, '.svg') || !is_file($file)) {
            return null;
        }
        return (string)file_get_contents($file);
    }

    private static function validKey(string $key): bool
    {
        return (bool)preg_match('/^[a-f0-9]{40}\.(svg|png|jpg|gif|webp)$/', $key);
    }

    private static function exists(Ctx $c, string $key): bool
    {
        return self::validKey($key) && is_file(self::dir($c) . '/' . $key);
    }

    private static function delete(Ctx $c, string $key): void
    {
        if (self::validKey($key)) {
            @unlink(self::dir($c) . '/' . $key);
        }
    }

    private static function dir(Ctx $c): string
    {
        return rtrim($c->app->cfg['storage'], '/') . '/logos';
    }
}
