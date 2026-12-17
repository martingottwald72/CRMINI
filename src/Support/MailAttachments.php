<?php
declare(strict_types=1);

namespace App\Support;

use App\Core\Ctx;
use App\Core\HttpException;

/**
 * Anhänge beim Schreiben einer Mail (E-036). Neue Dateien werden als Datei am Datensatz abgelegt (gleiche Prüfungen wie beim
 * Hochladen: Typ, Signatur, Größe) – so bleibt nachvollziehbar, was versendet wurde. Vorhandene Dateien sind nur wählbar,
 * wenn sie zu genau diesem Datensatz gehören; den Datensatz hat der Aufrufer über den Authorizer geladen.
 */
final class MailAttachments
{
    /** Höchstsumme aller Anhänge einer Mail (Base64 vergrößert um ein Drittel; übliche Mailserver nehmen 20–25 MB). */
    public const MAX_TOTAL = 15_000_000;
    public const MAX_FILES = 10;

    /**
     * Hochgeladene Dateien (Feld attachments[]) speichern und gewählte vorhandene Dateien (attach_existing[]) prüfen.
     * @return int[] Nummern der Anhänge
     */
    public static function collect(Ctx $c, string $resource, int $recordId): array
    {
        $existing = $c->req->inputIds('attach_existing');
        $uploads = self::uploads((array)($c->req->files['attachments'] ?? []));
        if (count($existing) + count($uploads) > self::MAX_FILES) {
            throw new HttpException(422, 'Höchstens ' . self::MAX_FILES . ' Anhänge je E-Mail.');
        }
        $ids = [];
        $total = 0;
        foreach ($existing as $aid) {
            $a = $c->db()->one('SELECT id, size_bytes FROM attachments WHERE tenant_id = ? AND id = ? AND resource = ? AND record_id = ? AND deleted_at IS NULL',
                [$c->tenantId(), $aid, $resource, $recordId]);
            if (!$a) {
                throw new HttpException(422, 'Eine gewählte Datei gehört nicht zu diesem Datensatz.');
            }
            $total += (int)$a['size_bytes'];
            $ids[] = (int)$a['id'];
        }
        foreach ($uploads as $f) {
            $total += (int)($f['size'] ?? 0);
        }
        if ($total > self::MAX_TOTAL) {
            throw new HttpException(422, 'Die Anhänge sind zusammen zu groß (höchstens 15 MB je E-Mail).');
        }
        foreach ($uploads as $f) {
            $ids[] = Attachments::store($c, $resource, $recordId, $f);
        }
        return array_values(array_unique($ids));
    }

    /** $_FILES-Eintrag eines Mehrfachfelds in einzelne Dateien zerlegen; leere Felder (nichts gewählt) entfallen. */
    public static function uploads(array $field): array
    {
        if (!isset($field['name'])) {
            return [];
        }
        if (!is_array($field['name'])) {
            return ($field['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE ? [] : [$field];
        }
        $out = [];
        foreach (array_keys($field['name']) as $i) {
            $f = [];
            foreach ($field as $k => $v) {
                $f[$k] = is_array($v) ? ($v[$i] ?? null) : $v;
            }
            if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $out[] = $f;
            }
        }
        return $out;
    }

    /** Dateinamen zu Anhangsnummern (für den Verlauf). */
    public static function names(Ctx $c, array $ids): array
    {
        $names = [];
        foreach ($ids as $aid) {
            $n = $c->db()->value('SELECT filename FROM attachments WHERE tenant_id = ? AND id = ?', [$c->tenantId(), (int)$aid]);
            if ($n !== null) {
                $names[] = (string)$n;
            }
        }
        return $names;
    }

    /** Dateien einer versendeten Nachricht (für Verlauf und Ticket). */
    public static function ofMessage(Ctx $c, int $messageId): array
    {
        return $c->db()->all('SELECT a.id, a.filename, a.size_bytes FROM outbound_attachments oa JOIN attachments a ON a.tenant_id = oa.tenant_id AND a.id = oa.attachment_id
            WHERE oa.tenant_id = ? AND oa.message_id = ? AND a.deleted_at IS NULL ORDER BY oa.id', [$c->tenantId(), $messageId]);
    }
}
