<?php
declare(strict_types=1);

namespace App\Marketing;

use App\Core\Db;
use App\Core\HttpException;

/** Zielgruppen (Segmente) als gespeicherte Filterregeln über Kontakte oder Leads. */
final class Segments
{
    /** Feld => [Bezeichnung, SQL-Ausdruck] – Ausdrücke stammen ausschließlich aus Code. */
    public const FIELDS = [
        'contact' => [
            'first_name' => ['Vorname', 'x.first_name'], 'last_name' => ['Nachname', 'x.last_name'], 'email' => ['E-Mail', 'x.email'],
            'position' => ['Position', 'x.position'], 'city' => ['Ort (Kontakt)', 'x.city'], 'source' => ['Quelle', 'x.source'],
            'lifecycle_stage' => ['Lebenszyklus', 'x.lifecycle_stage'], 'score' => ['Punktzahl', 'x.score'],
            'email_consent' => ['Einwilligung', 'x.email_consent'],
            'company.name' => ['Firma', '(SELECT co.name FROM companies co WHERE co.tenant_id = x.tenant_id AND co.id = x.company_id)'],
            'company.industry' => ['Branche', '(SELECT co.industry FROM companies co WHERE co.tenant_id = x.tenant_id AND co.id = x.company_id)'],
            'company.city' => ['Ort (Firma)', '(SELECT co.city FROM companies co WHERE co.tenant_id = x.tenant_id AND co.id = x.company_id)'],
            'company.customer_status' => ['Kundenstatus', '(SELECT co.customer_status FROM companies co WHERE co.tenant_id = x.tenant_id AND co.id = x.company_id)'],
            'company.employees' => ['Mitarbeitende', '(SELECT co.employees FROM companies co WHERE co.tenant_id = x.tenant_id AND co.id = x.company_id)'],
            'tag' => ['Schlagwort', null],
        ],
        'lead' => [
            'title' => ['Titel', 'x.title'], 'status' => ['Status', 'x.status'], 'source' => ['Quelle', 'x.source'], 'priority' => ['Priorität', 'x.priority'],
            'score' => ['Punktzahl', 'x.score'], 'email_consent' => ['Einwilligung', 'x.email_consent'], 'company_name' => ['Firma', 'x.company_name'],
            'email' => ['E-Mail', 'x.email'], 'tag' => ['Schlagwort', null],
        ],
    ];
    public const OPS = ['eq' => 'ist', 'neq' => 'ist nicht', 'contains' => 'enthält', 'empty' => 'ist leer', 'not_empty' => 'ist nicht leer',
        'gt' => 'größer als', 'lt' => 'kleiner als', 'in' => 'ist einer von'];

    /** Auswählbare Felder samt eigenen Feldern des Mandanten (Schlüssel cf.<feld>). */
    public static function fields(Db $db, int $tid, string $entity): array
    {
        $out = array_map(fn($f) => $f[0], self::FIELDS[$entity] ?? []);
        foreach ($db->all('SELECT field_key, label FROM custom_fields WHERE tenant_id = ? AND resource = ? ORDER BY position, id', [$tid, $entity === 'lead' ? 'lead' : 'contact']) as $f) {
            $out['cf.' . $f['field_key']] = $f['label'] . ' (eigenes Feld)';
        }
        return $out;
    }

    public static function validate(string $entity, array $rules): array
    {
        if (!isset(self::FIELDS[$entity])) {
            throw new HttpException(422, 'Unbekannte Zielgruppenart.');
        }
        $out = [];
        foreach ($rules as $r) {
            if (($r['field'] ?? '') === '') {
                continue;
            }
            $custom = preg_match('/^cf\.[a-z0-9_]{1,40}$/', (string)$r['field']) === 1;   // eigenes Feld (cf.<schlüssel>)
            if ((!$custom && !isset(self::FIELDS[$entity][$r['field']])) || !isset(self::OPS[$r['op'] ?? ''])) {
                throw new HttpException(422, 'Ungültige Filterregel.');
            }
            $out[] = ['field' => $r['field'], 'op' => $r['op'], 'value' => mb_substr(trim((string)($r['value'] ?? '')), 0, 190)];
        }
        return $out;
    }

    /**
     * SQL-Bedingung für ein Segment (Alias x). Mandanten- und Löschfilter enthalten.
     * @return array{0:string,1:array}
     */
    public static function where(int $tid, string $entity, string $mode, array $rules): array
    {
        $parts = [];
        $params = [];
        foreach ($rules as $r) {
            [$sql, $p] = self::cond($entity, $r);
            $parts[] = $sql;
            array_push($params, ...$p);
        }
        $where = 'x.tenant_id = ? AND x.deleted_at IS NULL';
        if ($entity === 'lead') {
            $where .= " AND x.status <> 'converted'";
        }
        if ($parts) {
            $where .= ' AND (' . implode($mode === 'any' ? ' OR ' : ' AND ', $parts) . ')';
        }
        return [$where, [$tid, ...$params]];
    }

    private static function cond(string $entity, array $r): array
    {
        $v = (string)$r['value'];
        if ($r['field'] === 'tag') {
            $exists = "EXISTS (SELECT 1 FROM taggings g JOIN tags t ON t.tenant_id = g.tenant_id AND t.id = g.tag_id
                WHERE g.tenant_id = x.tenant_id AND g.resource = '$entity' AND g.record_id = x.id AND LOWER(t.name) = LOWER(?))";
            return [$r['op'] === 'neq' ? "NOT $exists" : $exists, [$v]];
        }
        $colP = [];
        if (str_starts_with((string)$r['field'], 'cf.')) {
            // Wert eines eigenen Feldes; Schlüssel als Parameter, Ressource aus Code
            $col = "(SELECT v.value FROM custom_values v JOIN custom_fields f ON f.tenant_id = v.tenant_id AND f.id = v.field_id
                     WHERE v.tenant_id = x.tenant_id AND f.resource = '" . ($entity === 'lead' ? 'lead' : 'contact') . "' AND f.field_key = ? AND v.record_id = x.id)";
            $colP = [substr((string)$r['field'], 3)];
        } else {
            $col = self::FIELDS[$entity][$r['field']][1];
        }
        [$sql, $p] = self::op($r['op'], $col, $v);
        return [$sql, [...array_merge(...array_fill(0, max(1, substr_count($sql, $col)), $colP)), ...$p]];
    }

    private static function op(string $op, string $col, string $v): array
    {
        return match ($op) {
            'eq' => ["LOWER(COALESCE($col, '')) = LOWER(?)", [$v]],
            'neq' => ["LOWER(COALESCE($col, '')) <> LOWER(?)", [$v]],
            'contains' => ["LOWER(COALESCE($col, '')) LIKE LOWER(?) ESCAPE '!'", ['%' . strtr($v, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%']],
            'empty' => ["($col IS NULL OR $col = '')", []],
            'not_empty' => ["($col IS NOT NULL AND $col <> '')", []],
            'gt' => ["$col > ?", [is_numeric($v) ? $v + 0 : $v]],
            'lt' => ["$col < ?", [is_numeric($v) ? $v + 0 : $v]],
            'in' => (function () use ($col, $v) {
                $vals = array_values(array_filter(array_map(fn($s) => mb_strtolower(trim($s)), explode(',', $v)), fn($s) => $s !== ''));
                return $vals ? ["LOWER(COALESCE($col, '')) IN (" . Db::placeholders(count($vals)) . ')', $vals] : ['1 = 0', []];
            })(),
        };
    }

    /**
     * Treffer eines Segments, optional eingeschränkt auf den Sichtbereich der Person ([$sql, $params] mit Alias x).
     * @return int[]
     */
    public static function ids(Db $db, int $tid, array $segment, ?array $scope = null, int $limit = 10000): array
    {
        $entity = $segment['entity'];
        [$w, $p] = self::where($tid, $entity, $segment['match_mode'], json_decode($segment['rules'], true) ?: []);
        if ($scope) {
            $w .= ' AND ' . $scope[0];
            array_push($p, ...$scope[1]);
        }
        $table = $entity === 'lead' ? 'leads' : 'contacts';
        return array_map('intval', array_column($db->all("SELECT x.id FROM $table x WHERE $w ORDER BY x.id LIMIT $limit", $p), 'id'));
    }
}
