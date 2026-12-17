<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;
use App\Crm\Support;

/** Listenexport als CSV (Recht <ressource>.export, Sichtbereich des Exportrechts, Formelschutz über csv_safe). */
final class ExportController
{
    private const LISTS = [
        'contacts' => ['contact', "SELECT x.id AS _id, x.first_name AS Vorname, x.last_name AS Nachname, x.email AS \"E-Mail\", x.phone AS Telefon, x.position AS Position, co.name AS Unternehmen,
            x.city AS Ort, x.lifecycle_stage AS Lebenszyklus, x.score AS Punkte, x.email_consent AS Werbeeinwilligung, x.created_at AS Angelegt
            FROM contacts x LEFT JOIN companies co ON co.tenant_id = x.tenant_id AND co.id = x.company_id WHERE %s ORDER BY x.last_name, x.first_name"],
        'companies' => ['company', "SELECT x.id AS _id, x.name AS Name, x.industry AS Branche, x.city AS Ort, x.website AS Website, x.employees AS Mitarbeitende, x.customer_status AS Kundenstatus,
            x.created_at AS Angelegt FROM companies x WHERE %s ORDER BY x.name"],
        'leads' => ['lead', "SELECT x.id AS _id, x.title AS Bezeichnung, x.company_name AS Firma, x.contact_name AS Ansprechperson, x.email AS \"E-Mail\", x.phone AS Telefon, x.source AS Quelle,
            x.status AS Status, x.score AS Punkte, x.email_consent AS Werbeeinwilligung, x.created_at AS Angelegt FROM leads x WHERE %s ORDER BY x.created_at DESC"],
        'opportunities' => ['opportunity', "SELECT x.title AS Titel, co.name AS Unternehmen, s.name AS Phase, x.amount_cents AS \"Betrag (Cent)\", x.currency AS Währung, x.probability AS Wahrscheinlichkeit,
            x.expected_close_date AS \"Abschluss erwartet\", x.created_at AS Angelegt FROM opportunities x JOIN pipeline_stages s ON s.tenant_id = x.tenant_id AND s.id = x.stage_id
            LEFT JOIN companies co ON co.tenant_id = x.tenant_id AND co.id = x.company_id WHERE %s ORDER BY x.created_at DESC"],
        'cases' => ['case', "SELECT x.number AS Nummer, x.subject AS Betreff, x.status AS Status, x.priority AS Priorität, x.channel AS Kanal, x.created_at AS Eingang, x.resolved_at AS Gelöst,
            x.sla_breached AS \"SLA verletzt\", x.csat_score AS Zufriedenheit FROM cases x WHERE %s ORDER BY x.id DESC"],
        'contracts' => ['contract', "SELECT x.number AS Nummer, x.title AS Titel, co.name AS Unternehmen, x.status AS Status, x.start_date AS Beginn, x.end_date AS Ende,
            x.value_cents AS \"Wert (Cent)\", x.billing_interval AS Abrechnung FROM contracts x LEFT JOIN companies co ON co.tenant_id = x.tenant_id AND co.id = x.company_id WHERE %s ORDER BY x.number"],
        'quotes' => ['quote', "SELECT x.number AS Nummer, x.title AS Titel, co.name AS Unternehmen, x.status AS Status, x.current_version AS Version, v.amount_cents AS \"Netto (Cent)\",
            v.currency AS Währung, v.valid_until AS \"Gültig bis\", x.sent_at AS Versendet, x.decided_at AS Entschieden FROM quotes x
            LEFT JOIN quote_versions v ON v.tenant_id = x.tenant_id AND v.quote_id = x.id AND v.version_no = x.current_version
            LEFT JOIN companies co ON co.tenant_id = x.tenant_id AND co.id = x.company_id WHERE %s AND x.deleted_at IS NULL ORDER BY x.id DESC"],
        'orders' => ['order', "SELECT x.number AS Nummer, x.title AS Titel, co.name AS Unternehmen, x.status AS Status, x.amount_cents AS \"Betrag (Cent)\", x.currency AS Währung,
            x.ordered_at AS Beauftragt FROM orders x LEFT JOIN companies co ON co.tenant_id = x.tenant_id AND co.id = x.company_id WHERE %s AND x.deleted_at IS NULL ORDER BY x.id DESC"],
    ];

    /** Betragsspalten „… (Cent)“ als Euro-Betrag mit Komma ausgeben (Excel-tauglich), Spaltenname ohne „(Cent)“. */
    private static function money(array $row): array
    {
        $out = [];
        foreach ($row as $k => $v) {
            if (str_ends_with((string)$k, ' (Cent)')) {
                $k = substr((string)$k, 0, -7);
                $v = $v === null ? null : number_format((int)$v / 100, 2, ',', '');
            }
            $out[$k] = $v;
        }
        return $out;
    }

    /** Eigene Felder als zusätzliche Spalten (Kontakte, Unternehmen, Leads); interne Kennung entfernen. */
    private static function customColumns(Ctx $c, string $res, array $rows): array
    {
        if (!$rows || !array_key_exists('_id', $rows[0])) {
            return $rows;
        }
        $fields = $c->db()->all('SELECT id, label FROM custom_fields WHERE tenant_id = ? AND resource = ? ORDER BY position, id', [$c->tenantId(), $res]);
        $vals = [];
        if ($fields) {
            foreach (array_chunk(array_column($rows, '_id'), 500) as $chunk) {
                foreach ($c->db()->all('SELECT field_id, record_id, value FROM custom_values WHERE tenant_id = ? AND field_id IN (' . \App\Core\Db::placeholders(count($fields)) . ')
                                        AND record_id IN (' . \App\Core\Db::placeholders(count($chunk)) . ')', [$c->tenantId(), ...array_column($fields, 'id'), ...$chunk]) as $v) {
                    $vals[(int)$v['record_id']][(int)$v['field_id']] = $v['value'];
                }
            }
        }
        foreach ($rows as &$r) {
            $id = (int)$r['_id'];
            unset($r['_id']);
            foreach ($fields as $f) {
                $r[array_key_exists($f['label'], $r) ? $f['label'] . ' (eigenes Feld)' : $f['label']] = $vals[$id][(int)$f['id']] ?? '';
            }
        }
        return $rows;
    }

    public function export(Ctx $c): Response
    {
        $list = (string)($c->params['list'] ?? '');
        [$res, $sql] = self::LISTS[$list] ?? throw new HttpException(404, 'Unbekannte Liste.');
        $c->authz()->require("$res.export");
        [$w, $p] = $c->authz()->scopeSql($res, 'export', 'x');
        $rows = array_map([self::class, 'money'], $c->db()->all(sprintf($sql, $w) . ' LIMIT 50000', $p));
        $rows = self::customColumns($c, $res, $rows);
        $out = fopen('php://temp', 'w+');
        fwrite($out, "\xEF\xBB\xBF");
        if ($rows) {
            fputcsv($out, array_map('csv_safe', array_keys($rows[0])), ';', '"', '');   // auch Spaltennamen (frei benannte eigene Felder)
        }
        foreach ($rows as $r) {
            fputcsv($out, array_map('csv_safe', array_values($r)), ';', '"', '');
        }
        rewind($out);
        Support::audit($c, 'list.export', $res, 0, ['list' => $list, 'rows' => count($rows)]);
        return new Response((string)stream_get_contents($out), 200, ['Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="crmini-' . $list . '-' . gmdate('Y-m-d') . '.csv"']);
    }
}
