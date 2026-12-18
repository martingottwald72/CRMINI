<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Core\Response;
use App\Crm\Support;
use App\Service\Metrics;
use App\Service\TrainingExport;

/** Servicedesk: Kennzahlen (reports.read, Sichtbereich) und KI-Export gelöster Tickets (case.export, Sichtbereich des Exportrechts). E-035 */
final class ServiceDeskController
{
    public function metrics(Ctx $c): Response
    {
        $opt = ['from' => $c->req->q('from'), 'to' => $c->req->q('to'), 'area' => (int)$c->req->q('area'), 'assignee' => (int)$c->req->q('assignee'), 'channel' => $c->req->q('channel')];
        if ($c->req->q('range') !== '' && ctype_digit($c->req->q('range'))) {
            $days = max(1, min(730, (int)$c->req->q('range')));
            $opt['from'] = gmdate('Y-m-d', time() - ($days - 1) * 86400);
            $opt['to'] = gmdate('Y-m-d');
        }
        $tid = $c->tenantId();
        return $c->render('service/metrics/index', ['title' => 'Servicedesk-Kennzahlen', 'd' => Metrics::compute($c, $opt), 'opt' => $opt,
            'areas' => $c->db()->all('SELECT id, name FROM areas WHERE tenant_id = ? ORDER BY position', [$tid]),
            'members' => Support::members($c)]);
    }

    public function exportForm(Ctx $c): Response
    {
        return $c->render('service/metrics/export', ['title' => 'Lösungen für KI exportieren',
            'areas' => $c->db()->all('SELECT id, name FROM areas WHERE tenant_id = ? ORDER BY position', [$c->tenantId()])]);
    }

    public function export(Ctx $c): Response
    {
        $opt = ['from' => $c->req->q('from'), 'to' => $c->req->q('to'), 'format' => $c->req->q('format'), 'notes' => $c->req->q('notes') === '1',
            'pseudonymize' => $c->req->q('pseudonymize') === '0' ? '0' : '1', 'only_resolution' => $c->req->q('only_resolution') === '1', 'area' => (int)$c->req->q('area')];
        $r = TrainingExport::build($c, $opt);
        Support::audit($c, 'case.ai_export', 'case', 0, ['count' => $r['count'], 'format' => $opt['format'] ?: 'stream', 'pseudonymized' => $opt['pseudonymize'] === '1', 'notes' => $opt['notes']]);
        $name = 'crmini-ki-export-' . preg_replace('/[^a-z0-9-]/', '', (string)$c->tenant['slug']) . '-' . gmdate('Y-m-d') . '.jsonl';
        return new Response(implode("\n", $r['lines']) . ($r['lines'] ? "\n" : ''), 200, [
            'Content-Type' => 'application/x-ndjson; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
