<?php
declare(strict_types=1);

namespace App\Support;

use App\Core\Ctx;
use App\Core\HttpException;

/**
 * Dateianhänge an Datensätzen. Zugriff ausschließlich über den Elterndatensatz (Lesen → Download, Ändern → Hochladen/Entfernen).
 * Dateien liegen außerhalb des Webroots unter storage/files/<Mandant>/<Zufallsschlüssel>, nie unter dem Originalnamen.
 */
final class Attachments
{
    public const RESOURCES = ['case', 'quote', 'contract', 'company', 'contact', 'opportunity', 'project', 'lead', 'order'];
    /** Weitere Ablagen mit eigener Rechteprüfung im jeweiligen Controller (nicht über /files). */
    public const OWN_RESOURCES = ['newsletter'];
    public const MAX_BYTES = 10_000_000;
    /** Erlaubte Endungen → Inhaltstyp. Keine HTML-, SVG- oder Skriptdateien (aktiver Inhalt). */
    public const TYPES = [
        'pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp',
        'txt' => 'text/plain', 'csv' => 'text/csv', 'eml' => 'message/rfc822', 'msg' => 'application/vnd.ms-outlook',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'odt' => 'application/vnd.oasis.opendocument.text', 'ods' => 'application/vnd.oasis.opendocument.spreadsheet', 'zip' => 'application/zip',
    ];
    /** Dateisignaturen (Magic Bytes) für Formate mit festem Kopf. */
    private const MAGIC = ['pdf' => '%PDF', 'png' => "\x89PNG", 'jpg' => "\xFF\xD8\xFF", 'jpeg' => "\xFF\xD8\xFF", 'gif' => 'GIF8',
        'zip' => "PK\x03\x04", 'docx' => "PK\x03\x04", 'xlsx' => "PK\x03\x04", 'pptx' => "PK\x03\x04", 'odt' => "PK\x03\x04", 'ods' => "PK\x03\x04"];

    public static function list(Ctx $c, string $resource, int $id): array
    {
        return $c->db()->all('SELECT a.id, a.filename, a.mime, a.size_bytes, a.created_at, u.name AS uploader FROM attachments a LEFT JOIN users u ON u.id = a.uploaded_by_user_id
            WHERE a.tenant_id = ? AND a.resource = ? AND a.record_id = ? AND a.deleted_at IS NULL ORDER BY a.id DESC', [$c->tenantId(), $resource, $id]);
    }

    /** Auslieferung einer (bereits über den Elterndatensatz geprüften) Datei; inline nur für PDF und Bilder. */
    public static function send(Ctx $c, array $a, bool $inline = false): \App\Core\Response
    {
        $path = self::dir($c) . '/' . $a['storage_key'];
        if (!is_file($path)) {
            throw new HttpException(404, 'Datei nicht gefunden.');
        }
        $inline = $inline && in_array($a['mime'], ['application/pdf', 'image/png', 'image/jpeg', 'image/gif', 'image/webp'], true);
        $fallback = preg_replace('/[^A-Za-z0-9._-]+/', '_', $a['filename']);
        return new \App\Core\Response((string)file_get_contents($path), 200, [
            'Content-Type' => $a['mime'],
            'Content-Disposition' => ($inline ? 'inline' : 'attachment') . '; filename="' . $fallback . '"; filename*=UTF-8\'\'' . rawurlencode($a['filename']),
            'Content-Length' => (string)$a['size_bytes'],
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public static function dir(Ctx $c): string
    {
        return rtrim($c->app->cfg['storage'], '/') . '/files/' . $c->tenantId();
    }

    /** @param array $f Eintrag aus $_FILES */
    public static function store(Ctx $c, string $resource, int $id, array $f): int
    {
        if (!in_array($resource, self::RESOURCES, true) && !in_array($resource, self::OWN_RESOURCES, true)) {
            throw new HttpException(422, 'Anhänge sind hier nicht möglich.');
        }
        if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new HttpException(422, ($f['error'] ?? 0) === UPLOAD_ERR_INI_SIZE || ($f['error'] ?? 0) === UPLOAD_ERR_FORM_SIZE
                ? 'Die Datei ist zu groß (höchstens 10 MB).' : 'Bitte eine Datei auswählen.');
        }
        $tmp = (string)$f['tmp_name'];
        $trusted = is_uploaded_file($tmp) || (($c->app->cfg['env'] ?? '') === 'test' && !empty($f['_test']));
        if (!$trusted || !is_file($tmp)) {
            throw new HttpException(422, 'Upload ungültig.');
        }
        $size = filesize($tmp);
        if ($size === 0 || $size > self::MAX_BYTES) {
            throw new HttpException(422, 'Die Datei ist leer oder größer als 10 MB.');
        }
        $name = self::cleanName((string)$f['name']);
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!isset(self::TYPES[$ext])) {
            throw new HttpException(422, 'Dieser Dateityp ist nicht erlaubt. Erlaubt: ' . implode(', ', array_keys(self::TYPES)) . '.');
        }
        $head = (string)file_get_contents($tmp, false, null, 0, 8);
        if (isset(self::MAGIC[$ext]) && !str_starts_with($head, self::MAGIC[$ext])) {
            throw new HttpException(422, 'Der Dateiinhalt passt nicht zur Endung .' . $ext . '.');
        }
        if ($ext === 'webp' && substr((string)file_get_contents($tmp, false, null, 8, 4), 0, 4) !== 'WEBP') {
            throw new HttpException(422, 'Der Dateiinhalt passt nicht zur Endung .webp.');
        }
        $dir = self::dir($c);
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException('Ablage nicht beschreibbar');
        }
        $key = bin2hex(random_bytes(20));
        if (!copy($tmp, "$dir/$key")) {
            throw new \RuntimeException('Datei konnte nicht gespeichert werden');
        }
        @unlink($tmp);
        return $c->db()->insert('attachments', ['tenant_id' => $c->tenantId(), 'resource' => $resource, 'record_id' => $id, 'filename' => $name,
            'mime' => self::TYPES[$ext], 'size_bytes' => $size, 'sha256' => hash_file('sha256', "$dir/$key"), 'storage_key' => $key,
            'uploaded_by_user_id' => $c->userId(), 'created_at' => utc_now()]);
    }

    /**
     * Datei aus einer eingegangenen E-Mail ablegen (E-035) – dieselben Regeln wie beim Hochladen (Typ, Signatur, Größe).
     * @return int|null Nummer des Anhangs, null wenn abgelehnt
     */
    public static function storeBytes(\App\Core\Db $db, string $storage, int $tid, string $resource, int $id, string $name, string $bytes, ?int $userId = null): ?int
    {
        $size = strlen($bytes);
        $name = self::cleanName($name);
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($resource, self::RESOURCES, true) || $size === 0 || $size > self::MAX_BYTES || !isset(self::TYPES[$ext])) {
            return null;
        }
        if ((isset(self::MAGIC[$ext]) && !str_starts_with($bytes, self::MAGIC[$ext])) || ($ext === 'webp' && substr($bytes, 8, 4) !== 'WEBP')) {
            return null;
        }
        $dir = rtrim($storage, '/') . '/files/' . $tid;
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException('Ablage nicht beschreibbar');
        }
        $key = bin2hex(random_bytes(20));
        if (file_put_contents("$dir/$key", $bytes) !== $size) {
            throw new \RuntimeException('Datei konnte nicht gespeichert werden');
        }
        return $db->insert('attachments', ['tenant_id' => $tid, 'resource' => $resource, 'record_id' => $id, 'filename' => $name,
            'mime' => self::TYPES[$ext], 'size_bytes' => $size, 'sha256' => hash('sha256', $bytes), 'storage_key' => $key,
            'uploaded_by_user_id' => $userId, 'created_at' => utc_now()]);
    }

    public static function cleanName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u', '', $name) ?? '';   // Schreibrichtungs- und unsichtbare Zeichen (täuschende Endungen)
        $name = preg_replace('/[\x00-\x1F\x7F"\\\\\/:*?<>|]+/u', '_', $name) ?? 'datei';
        $name = trim($name, ". \t");
        return mb_substr($name !== '' ? $name : 'datei', -150);
    }

    public static function humanSize(int $bytes): string
    {
        return $bytes >= 1_000_000 ? number_format($bytes / 1_000_000, 1, ',', '.') . ' MB' : max(1, (int)round($bytes / 1000)) . ' KB';
    }
}
