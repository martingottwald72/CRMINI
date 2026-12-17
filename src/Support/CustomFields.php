<?php
declare(strict_types=1);

namespace App\Support;

use App\Core\Db;
use App\Core\HttpException;

/** Eigene Felder je Bereich (vom Mandanten definiert), Werte typgeprüft gespeichert. */
final class CustomFields
{
    public const RESOURCES = ['contact' => 'Kontakte', 'company' => 'Unternehmen', 'lead' => 'Leads', 'opportunity' => 'Verkaufschancen', 'case' => 'Tickets', 'contract' => 'Verträge'];
    public const TYPES = ['text' => 'Text', 'number' => 'Zahl', 'date' => 'Datum', 'select' => 'Auswahl', 'checkbox' => 'Ja/Nein'];
    public const MAX_PER_RESOURCE = 30;

    public static function defs(Db $db, int $tid, string $resource): array
    {
        return $db->all('SELECT * FROM custom_fields WHERE tenant_id = ? AND resource = ? ORDER BY position, id', [$tid, $resource]);
    }

    /** @return array<int, ?string> field_id => Wert */
    public static function values(Db $db, int $tid, string $resource, int $id): array
    {
        $out = [];
        foreach ($db->all('SELECT v.field_id, v.value FROM custom_values v JOIN custom_fields f ON f.tenant_id = v.tenant_id AND f.id = v.field_id
                           WHERE v.tenant_id = ? AND f.resource = ? AND v.record_id = ?', [$tid, $resource, $id]) as $r) {
            $out[(int)$r['field_id']] = $r['value'];
        }
        return $out;
    }

    public static function options(array $def): array
    {
        return array_values(array_filter(array_map('trim', explode("\n", (string)$def['options'])), fn($o) => $o !== ''));
    }

    /** Werte aus dem Formular (cf[field_id]) prüfen und speichern. */
    public static function save(Db $db, int $tid, string $resource, int $id, array $input): void
    {
        $now = utc_now();
        // erst alle Werte prüfen, dann gemeinsam schreiben – ein ungültiger Wert ändert nichts
        $vals = [];
        foreach (self::defs($db, $tid, $resource) as $d) {
            $raw = $d['type'] === 'checkbox' ? (empty($input[$d['id']]) ? '0' : '1') : trim((string)($input[$d['id']] ?? ''));
            $vals[(int)$d['id']] = self::normalize($d, $raw);
        }
        $db->tx(function (Db $db) use ($tid, $id, $vals, $now): void {
            foreach ($vals as $fid => $v) {
                $db->run('DELETE FROM custom_values WHERE tenant_id = ? AND field_id = ? AND record_id = ?', [$tid, $fid, $id]);
                if ($v !== null && $v !== '') {
                    $db->insert('custom_values', ['tenant_id' => $tid, 'field_id' => $fid, 'record_id' => $id, 'value' => $v, 'updated_at' => $now]);
                }
            }
        });
    }

    public static function normalize(array $d, string $raw): ?string
    {
        if ($raw === '') {
            return null;
        }
        switch ($d['type']) {
            case 'number':
                $n = str_replace([' ', "\u{00A0}"], '', $raw);
                // deutsches Format (1.234,5) oder Punkt als Dezimaltrenner (1234.5)
                $n = str_contains($n, ',') ? str_replace(',', '.', str_replace('.', '', $n)) : $n;
                if (!is_numeric($n) || !is_finite((float)$n) || abs((float)$n) >= 1e15) {
                    throw new HttpException(422, "„{$d['label']}“: bitte eine Zahl (höchstens 15 Stellen) angeben.");
                }
                return (string)(0 + $n);
            case 'date':
                $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
                if (!$dt || $dt->format('Y-m-d') !== $raw) {
                    throw new HttpException(422, "„{$d['label']}“: bitte ein gültiges Datum angeben.");
                }
                return $raw;
            case 'select':
                if (!in_array($raw, self::options($d), true)) {
                    throw new HttpException(422, "„{$d['label']}“: ungültige Auswahl.");
                }
                return $raw;
            case 'checkbox':
                return $raw === '1' ? '1' : null;
            default:
                return mb_substr($raw, 0, 2000);
        }
    }

    public static function display(array $d, ?string $v): string
    {
        if ($v === null || $v === '') {
            return '–';
        }
        return match ($d['type']) {
            'checkbox' => $v === '1' ? 'ja' : 'nein',
            'date' => fmt_date($v),
            'number' => str_contains($v, '.') ? number_format((float)$v, 2, ',', '.') : number_format((int)$v, 0, ',', '.'),
            default => $v,
        };
    }
}
