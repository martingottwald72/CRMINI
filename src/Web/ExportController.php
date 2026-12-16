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
        'contacts' => ['contact', "SELECT x.first_name AS Vorname, x.last_name AS Nachname, x.email AS \"E-Mail\", x.phone AS Telefon, x.position AS Position, co.name AS Unternehmen,
            x.city AS Ort, x.lifecycle_stage AS Lebenszyklus, x.score AS Punkte, x.email_consent AS Werbeeinwilligung, x.created_at AS Angelegt
            FROM contacts x LEFT JOIN companies co ON co.tenant_id = x.tenant_id AND co.id = x.company_id WHERE %s ORDER BY x.last_name, x.first_name"],
        'companies' => ['company', "SELECT x.name AS Name, x.industry AS Branche, x.city AS Ort, x.website AS Website, x.employees AS Mitarbeitende, x.customer_status AS Kundenstatus,
            x.created_at AS Angelegt FROM companies x WHERE %s ORDER BY x.name"],
        'leads' => ['lead', "SELECT x.title AS Bezeichnung, x.company_name AS Firma, x.contact_name AS Ansprechperson, x.email AS \"E-Mail\", x.phone AS Telefon, x.source AS Quelle,
            x.status AS Status, x.score AS Punkte, x.email_consent AS Werbeeinwilligung, x.created_at AS Angelegt FROM leads x WHERE %s ORDER BY x.created_at DESC"],
        'opportunities' => ['opportunity', "SELECT x.title AS Titel, co.name AS Unternehmen, s.name AS Phase, x.amount_cents AS \"Betrag (Cent)\", x.currency AS Währung, x.probability AS Wahrscheinlichkeit,
            x.expected_close_date AS \"Abschluss erwartet\", x.created_at AS Angelegt FROM opportunities x JOIN pipeline_stages s ON s.tenant_id = x.tenant_id AND s.id = x.stage_id
            LEFT JOIN companies co ON co.tenant_id = x.tenant_id AND co.id = x.company_id WHERE %s ORDER BY x.created_at DESC"],
        'cases' => ['case', "SELECT x.number AS Nummer, x.subject AS Betreff, x.status AS Status, x.priority AS Priorität, x.channel AS Kanal, x.created_at AS Eingang, x.resolved_at AS Gelöst,
            x.sla_breached AS \"SLA verletzt\", x.csat_score AS Zufriedenheit FROM cases x WHERE %s ORDER BY x.id DESC"],
        'contracts' => ['contract', "SELECT x.number AS Nummer, x.title AS Titel, co.name AS Unternehmen, x.status AS Status, x.start_date AS Beginn, x.end_date AS Ende,
            x.value_cents AS \"Wert (Cent)\", x.billing_interval AS Abrechnung FROM contracts x LEFT JOIN companies co ON co.tenant_id = x.tenant_id AND co.id = x.company_id WHERE %s ORDER BY x.number"],
    ];

    public function export(Ctx $c): Response
    {
        $list = (string)($c->params['list'] ?? '');
        [$res, $sql] = self::LISTS[$list] ?? throw new HttpException(404, 'Unbekannte Liste.');
        $c->authz()->require("$res.export");
        [$w, $p] = $c->authz()->scopeSql($res, 'export', 'x');
        $rows = $c->db()->all(sprintf($sql, $w) . ' LIMIT 50000', $p);
        $out = fopen('php://temp', 'w+');
        fwrite($out, "\xEF\xBB\xBF");
        if ($rows) {
            fputcsv($out, array_keys($rows[0]), ';', '"', '');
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
