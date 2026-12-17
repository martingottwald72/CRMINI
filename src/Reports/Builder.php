<?php
declare(strict_types=1);

namespace App\Reports;

use App\Core\Ctx;
use App\Core\HttpException;

/**
 * Berichtsbaukasten: Datenquelle × Gruppierung × Kennzahl × Zeitraum. Ausschließlich Positivlisten (keine freien SQL-Teile),
 * Sichtbereich der jeweiligen Ressource. Ergebnis als Tabelle und CSV; Einstellungen stehen in der Adresse (Lesezeichen).
 */
final class Builder
{
    /** Quelle => [Ressource, Tabelle, Bezeichnung, Gruppierungen [Schlüssel => [SQL-Ausdruck, Join, Bezeichnung]], Summenfelder] */
    public static function sources(Ctx $c): array
    {
        $mon = $c->db()->driver === 'mysql' ? "DATE_FORMAT(x.created_at, '%Y-%m')" : "substr(x.created_at, 1, 7)";
        $owner = ['u.name', 'LEFT JOIN users u ON u.id = x.owner_user_id', 'Verantwortlich'];
        // eigene Felder als Gruppierung (Feldkennung aus der Datenbank, als Ganzzahl eingesetzt – keine Eingabe im SQL)
        $custom = [];
        foreach ($c->db()->all("SELECT id, resource, label FROM custom_fields WHERE tenant_id = ? AND resource IN ('contact','lead') ORDER BY position, id", [$c->tenantId()]) as $f) {
            $custom[$f['resource']]['cf' . (int)$f['id']] = ['cfv.value', 'LEFT JOIN custom_values cfv ON cfv.tenant_id = x.tenant_id AND cfv.record_id = x.id AND cfv.field_id = ' . (int)$f['id'],
                $f['label'] . ' (eigenes Feld)'];
        }
        return [
            'opportunity' => ['opportunity', 'opportunities', 'Verkaufschancen', [
                'stage' => ['s.name', 'JOIN pipeline_stages s ON s.tenant_id = x.tenant_id AND s.id = x.stage_id', 'Phase'],
                'kind' => ['s.kind', 'JOIN pipeline_stages s ON s.tenant_id = x.tenant_id AND s.id = x.stage_id', 'Ergebnis (offen/gewonnen/verloren)'],
                'owner' => $owner, 'month' => [$mon, '', 'Monat (angelegt)'],
                'campaign' => ['cp.name', 'LEFT JOIN campaigns cp ON cp.tenant_id = x.tenant_id AND cp.id = x.campaign_id', 'Kampagne'],
                'industry' => ['co.industry', 'LEFT JOIN companies co ON co.tenant_id = x.tenant_id AND co.id = x.company_id', 'Branche'],
                'lost_reason' => ['x.lost_reason', '', 'Verlustgrund'],
            ], ['amount_cents' => 'Betrag']],
            'lead' => ['lead', 'leads', 'Leads', [
                'status' => ['x.status', '', 'Status'], 'source' => ['x.source', '', 'Quelle'], 'owner' => $owner, 'month' => [$mon, '', 'Monat (angelegt)'],
                'area' => ['ar.name', 'LEFT JOIN areas ar ON ar.tenant_id = x.tenant_id AND ar.id = x.area_id', 'Bereich'],
                'campaign' => ['cp.name', 'LEFT JOIN campaigns cp ON cp.tenant_id = x.tenant_id AND cp.id = x.campaign_id', 'Kampagne'],
            ] + ($custom['lead'] ?? []), []],
            'case' => ['case', 'cases', 'Tickets', [
                'status' => ['x.status', '', 'Status'], 'priority' => ['x.priority', '', 'Priorität'], 'channel' => ['x.channel', '', 'Kanal'],
                'category' => ['x.category', '', 'Kategorie'], 'month' => [$mon, '', 'Monat (Eingang)'],
                'area' => ['ar.name', 'LEFT JOIN areas ar ON ar.tenant_id = x.tenant_id AND ar.id = x.area_id', 'Bereich'],
                'assignee' => ['u.name', 'LEFT JOIN users u ON u.id = x.assignee_user_id', 'Zuständig'],
                'sla' => ['x.sla_breached', '', 'SLA verletzt (1 = ja)'],
            ], ['csat_score' => 'Zufriedenheit']],
            'contact' => ['contact', 'contacts', 'Kontakte', [
                'lifecycle' => ['x.lifecycle_stage', '', 'Lebenszyklus'], 'consent' => ['x.email_consent', '', 'Werbeeinwilligung'], 'source' => ['x.source', '', 'Quelle'],
                'city' => ['x.city', '', 'Ort'], 'role' => ['x.contact_role', '', 'Rolle im Kaufprozess'], 'owner' => $owner, 'month' => [$mon, '', 'Monat (angelegt)'],
            ] + ($custom['contact'] ?? []), ['score' => 'Punkte']],
            'contract' => ['contract', 'contracts', 'Verträge', [
                'status' => ['x.status', '', 'Status'], 'interval' => ['x.billing_interval', '', 'Abrechnung'],
                'product' => ['p.name', 'LEFT JOIN products p ON p.tenant_id = x.tenant_id AND p.id = x.product_id', 'Produkt'], 'owner' => $owner,
            ], ['value_cents' => 'Wert je Abrechnung']],
            'activity' => ['activity', 'activities', 'Aktivitäten', [
                'type' => ['x.type', '', 'Art'], 'assignee' => ['u.name', 'LEFT JOIN users u ON u.id = x.assignee_user_id', 'Zuständig'], 'month' => [$mon, '', 'Monat (angelegt)'],
            ], []],
        ];
    }

    public const MEASURES = ['count' => 'Anzahl', 'sum' => 'Summe', 'avg' => 'Durchschnitt'];

    /** @return array{columns: list<string>, rows: list<array>, label: string} */
    public static function run(Ctx $c, string $source, string $group, string $measure, string $field, ?string $from, ?string $to): array
    {
        $src = self::sources($c)[$source] ?? throw new HttpException(422, 'Unbekannte Datenquelle.');
        [$res, $table, $label, $groups, $sums] = $src;
        $g = $groups[$group] ?? throw new HttpException(422, 'Unbekannte Gruppierung.');
        if (!isset(self::MEASURES[$measure]) || ($measure !== 'count' && !isset($sums[$field]))) {
            throw new HttpException(422, 'Unbekannte Kennzahl.');
        }
        $c->authz()->require('reports.read');
        [$w, $p] = $c->authz()->scopeSql($res, 'read', 'x');
        if ($from) {
            $w .= ' AND x.created_at >= ?';
            $p[] = $from . ' 00:00:00';
        }
        if ($to) {
            $w .= ' AND x.created_at <= ?';
            $p[] = $to . ' 23:59:59';
        }
        $agg = match ($measure) {
            'count' => 'COUNT(*)',
            'sum' => "SUM(x.$field)",
            'avg' => "AVG(x.$field)",
        };
        $rows = $c->db()->all("SELECT {$g[0]} AS grp, COUNT(*) AS n, $agg AS val FROM $table x {$g[1]} WHERE $w GROUP BY {$g[0]} ORDER BY val DESC LIMIT 200", $p);
        $money = in_array($field, ['amount_cents', 'value_cents'], true) && $measure !== 'count';
        $out = array_map(fn($r) => [$r['grp'] === null || $r['grp'] === '' ? '(leer)' : (string)$r['grp'], (int)$r['n'],
            $measure === 'count' ? (int)$r['val'] : ($money ? fmt_money((int)round((float)$r['val'])) : number_format((float)$r['val'], $measure === 'avg' ? 1 : 0, ',', '.'))], $rows);
        return ['columns' => [$g[2], 'Anzahl', $measure === 'count' ? 'Anzahl' : self::MEASURES[$measure] . ' ' . $sums[$field]], 'rows' => $out, 'label' => $label];
    }
}
