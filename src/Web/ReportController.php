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

    /** Berichtsbaukasten (frei zusammengestellte Auswertung, optional als CSV). */
    public function builder(Ctx $c): Response
    {
        $sources = \App\Reports\Builder::sources($c);
        $source = $c->req->q('source', 'opportunity');
        $source = isset($sources[$source]) ? $source : 'opportunity';
        $group = $c->req->q('group', array_key_first($sources[$source][3]));
        $measure = $c->req->q('measure', 'count');
        $field = $c->req->q('field', (string)array_key_first($sources[$source][4]));
        $from = $c->req->q('from') ?: null;
        $to = $c->req->q('to') ?: null;
        foreach ([$from, $to] as $d) {
            if ($d !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
                throw new HttpException(422, 'Datum als JJJJ-MM-TT.');
            }
        }
        $result = null;
        $error = null;
        if ($c->req->q('run') === '1') {
            try {
                $c->authz()->require($sources[$source][0] . '.read');
                $result = \App\Reports\Builder::run($c, $source, $group, $measure, $field, $from, $to);
            } catch (HttpException $e) {
                if ($e->status !== 422) {
                    throw $e;
                }
                $error = $e->getMessage();
            }
        }
        if ($result && $c->req->q('csv') === '1') {
            $c->authz()->require($sources[$source][0] . '.export');
            $out = fopen('php://temp', 'w+');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $result['columns'], ';', '"', '');
            foreach ($result['rows'] as $r) {
                fputcsv($out, array_map('csv_safe', $r), ';', '"', '');
            }
            rewind($out);
            \App\Crm\Support::audit($c, 'report.export', $sources[$source][0], 0, ['builder' => compact('source', 'group', 'measure', 'field')]);
            return new Response((string)stream_get_contents($out), 200, ['Content-Type' => 'text/csv; charset=utf-8',
                'Content-Disposition' => 'attachment; filename="crmini-bericht-' . $source . '-' . $group . '-' . gmdate('Y-m-d') . '.csv"']);
        }
        return $c->render('reports/builder', ['title' => 'Berichtsbaukasten', 'sources' => $sources, 'source' => $source, 'group' => $group, 'measure' => $measure,
            'field' => $field, 'from' => $from, 'to' => $to, 'result' => $result, 'error' => $error], $error ? 422 : 200);
    }
}
