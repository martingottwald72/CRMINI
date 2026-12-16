<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;
use App\Reports\Reports;

/** Auswertungen (Web) mit CSV-Export – gleiche Datenbasis wie die API. */
final class ReportController
{
    public function index(Ctx $c): Response
    {
        $name = $c->req->q('r', 'sales');
        if (!isset(Reports::NAMES[$name])) {
            throw new HttpException(404, 'Unbekannte Auswertung.');
        }
        $opt = ['from' => $c->req->q('from'), 'to' => $c->req->q('to')];
        return $c->render('reports/index', ['title' => 'Auswertungen', 'name' => $name, 'data' => Reports::run($c, $name, $opt), 'opt' => $opt]);
    }

    /** CSV-Export einer Tabelle aus der Auswertung (Formelschutz, Export-Recht je nach Bereich). */
    public function export(Ctx $c): Response
    {
        $name = $c->req->q('r');
        $table = $c->req->q('t');
        $map = ['sales' => ['pipeline' => 'opportunity', 'by_owner' => 'opportunity', 'lost_reasons' => 'opportunity', 'forecast' => 'opportunity'],
            'marketing' => ['campaigns' => 'campaign', 'sources' => 'lead'], 'service' => ['by_area' => 'case', 'by_assignee' => 'case'],
            'customers' => ['renewals_90d' => 'contract', 'top_customers' => 'company', 'at_risk' => 'company'], 'activities' => ['by_assignee' => 'activity']];
        $res = $map[$name][$table] ?? throw new HttpException(404, 'Unbekannte Tabelle.');
        $c->authz()->require("$res.export");
        $rows = Reports::run($c, $name, ['from' => $c->req->q('from'), 'to' => $c->req->q('to')])[$table] ?? [];
        $out = fopen('php://temp', 'w+');
        fwrite($out, "\xEF\xBB\xBF");
        $first = true;
        foreach ($rows as $r) {
            $r = array_filter($r, fn($v) => !is_array($v));
            if ($first) {
                fputcsv($out, array_keys($r), ';', '"', '');
                $first = false;
            }
            fputcsv($out, array_map('csv_safe', array_values($r)), ';', '"', '');
        }
        rewind($out);
        \App\Crm\Support::audit($c, 'report.export', $res, 0, ['report' => $name, 'table' => $table]);
        return new Response((string)stream_get_contents($out), 200, ['Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="crmini-' . $name . '-' . $table . '-' . gmdate('Y-m-d') . '.csv"']);
    }
}
