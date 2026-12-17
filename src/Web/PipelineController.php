<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Response;
use App\Crm\Support;

/** Pipelines und Phasen pflegen (tenant.admin). Jede Pipeline braucht mindestens eine offene, eine Gewonnen- und eine Verloren-Phase. */
final class PipelineController
{
    public const KINDS = ['open' => 'offen', 'won' => 'gewonnen', 'lost' => 'verloren'];

    public function index(Ctx $c, ?string $error = null): Response
    {
        $tid = $c->tenantId();
        $pipelines = $c->db()->all('SELECT p.*, (SELECT COUNT(*) FROM opportunities o WHERE o.tenant_id = p.tenant_id AND o.pipeline_id = p.id AND o.deleted_at IS NULL) AS opps
                                    FROM pipelines p WHERE p.tenant_id = ? ORDER BY p.is_default DESC, p.name', [$tid]);
        foreach ($pipelines as &$p) {
            $p['stages'] = $c->db()->all('SELECT s.*, (SELECT COUNT(*) FROM opportunities o WHERE o.tenant_id = s.tenant_id AND o.stage_id = s.id) AS used
                                          FROM pipeline_stages s WHERE s.tenant_id = ? AND s.pipeline_id = ? ORDER BY s.position', [$tid, $p['id']]);
        }
        return $c->render('admin/pipelines', ['title' => 'Pipelines & Phasen', 'pipelines' => $pipelines, 'error' => $error], $error ? 422 : 200);
    }

    public function save(Ctx $c): Response
    {
        $db = $c->db();
        $tid = $c->tenantId();
        $act = $c->req->input('action');
        try {
            $db->tx(function (Db $db) use ($c, $tid, $act): void {
                switch ($act) {
                    case 'pipeline_add':
                        $name = trim($c->req->input('name'));
                        Support::required($name, 'Name');
                        $pid = $db->insert('pipelines', ['tenant_id' => $tid, 'name' => mb_substr($name, 0, 100), 'is_default' => 0]);
                        $def = (int)$db->value('SELECT id FROM pipelines WHERE tenant_id = ? AND is_default = 1', [$tid]);
                        foreach ($db->all('SELECT name, position, probability, kind FROM pipeline_stages WHERE tenant_id = ? AND pipeline_id = ? ORDER BY position', [$tid, $def]) as $s) {
                            $db->insert('pipeline_stages', $s + ['tenant_id' => $tid, 'pipeline_id' => $pid]);
                        }
                        break;
                    case 'pipeline_update':
                        $p = $this->pipeline($c);
                        $name = trim($c->req->input('name'));
                        Support::required($name, 'Name');
                        $db->run('UPDATE pipelines SET name = ? WHERE tenant_id = ? AND id = ?', [mb_substr($name, 0, 100), $tid, $p['id']]);
                        if ($c->req->input('is_default') === '1') {
                            $db->run('UPDATE pipelines SET is_default = CASE WHEN id = ? THEN 1 ELSE 0 END WHERE tenant_id = ?', [$p['id'], $tid]);
                        }
                        break;
                    case 'pipeline_delete':
                        $p = $this->pipeline($c);
                        if ((int)$p['is_default'] === 1 || $db->value('SELECT 1 FROM opportunities WHERE tenant_id = ? AND pipeline_id = ?', [$tid, $p['id']])) {
                            throw new HttpException(422, 'Die Standard-Pipeline und Pipelines mit Chancen können nicht gelöscht werden.');
                        }
                        $db->run('DELETE FROM pipeline_stages WHERE tenant_id = ? AND pipeline_id = ?', [$tid, $p['id']]);
                        $db->run('DELETE FROM pipelines WHERE tenant_id = ? AND id = ?', [$tid, $p['id']]);
                        break;
                    case 'stage_add':
                        $p = $this->pipeline($c);
                        $pos = (int)$db->value("SELECT COALESCE(MAX(position), 0) FROM pipeline_stages WHERE tenant_id = ? AND pipeline_id = ? AND kind = 'open'", [$tid, $p['id']]) + 1;
                        $db->run("UPDATE pipeline_stages SET position = position + 1 WHERE tenant_id = ? AND pipeline_id = ? AND position >= ?", [$tid, $p['id'], $pos]);
                        $db->insert('pipeline_stages', $this->stageInput($c) + ['tenant_id' => $tid, 'pipeline_id' => (int)$p['id'], 'position' => $pos]);
                        break;
                    case 'stage_update':
                        $s = $this->stage($c);
                        $in = $this->stageInput($c);
                        if ($in['kind'] !== $s['kind'] && $db->value('SELECT 1 FROM opportunities WHERE tenant_id = ? AND stage_id = ?', [$tid, $s['id']])) {
                            throw new HttpException(422, 'Die Art einer Phase mit Chancen lässt sich nicht ändern. Bitte eine neue Phase anlegen und die Chancen verschieben.');
                        }
                        $db->update('pipeline_stages', $in, 'tenant_id = ? AND id = ?', [$tid, $s['id']]);
                        if ((int)$in['probability'] !== (int)$s['probability']) {
                            // offene Chancen übernehmen die neue Wahrscheinlichkeit der Phase
                            $db->run('UPDATE opportunities SET probability = ?, version = version + 1, updated_at = ? WHERE tenant_id = ? AND stage_id = ?', [$in['probability'], utc_now(), $tid, $s['id']]);
                        }
                        break;
                    case 'stage_move':
                        $s = $this->stage($c);
                        $dir = $c->req->input('dir') === 'up' ? -1 : 1;
                        $other = $db->one('SELECT * FROM pipeline_stages WHERE tenant_id = ? AND pipeline_id = ? AND position ' . ($dir < 0 ? '<' : '>') . ' ? ORDER BY position ' . ($dir < 0 ? 'DESC' : 'ASC') . ' LIMIT 1',
                            [$tid, $s['pipeline_id'], $s['position']]);
                        if ($other) {
                            $db->run('UPDATE pipeline_stages SET position = ? WHERE tenant_id = ? AND id = ?', [$other['position'], $tid, $s['id']]);
                            $db->run('UPDATE pipeline_stages SET position = ? WHERE tenant_id = ? AND id = ?', [$s['position'], $tid, $other['id']]);
                        }
                        break;
                    case 'stage_delete':
                        $s = $this->stage($c);
                        if ($db->value('SELECT 1 FROM opportunities WHERE tenant_id = ? AND stage_id = ?', [$tid, $s['id']])) {
                            throw new HttpException(422, 'In dieser Phase liegen noch Chancen. Bitte zuerst verschieben.');
                        }
                        $db->run('DELETE FROM pipeline_stages WHERE tenant_id = ? AND id = ?', [$tid, $s['id']]);
                        break;
                    default:
                        throw new HttpException(422, 'Unbekannte Aktion.');
                }
                // Jede Pipeline bleibt vollständig
                foreach ($db->all('SELECT id, name FROM pipelines WHERE tenant_id = ?', [$tid]) as $p) {
                    foreach (array_keys(self::KINDS) as $k) {
                        if (!$db->value('SELECT 1 FROM pipeline_stages WHERE tenant_id = ? AND pipeline_id = ? AND kind = ?', [$tid, $p['id'], $k])) {
                            throw new HttpException(422, "Pipeline „{$p['name']}“ braucht mindestens eine Phase der Art „" . self::KINDS[$k] . '“.');
                        }
                    }
                }
            });
        } catch (HttpException $e) {
            if ($e->status !== 422) {
                throw $e;
            }
            return $this->index($c, $e->getMessage());
        }
        Support::audit($c, 'pipeline.' . $act, 'tenant', $tid);
        $c->flash('success', 'Gespeichert.');
        return $c->redirect($c->t('/settings/pipelines'));
    }

    private function pipeline(Ctx $c): array
    {
        return $c->db()->one('SELECT * FROM pipelines WHERE tenant_id = ? AND id = ?', [$c->tenantId(), (int)$c->req->input('pipeline_id')])
            ?? throw new HttpException(404, 'Pipeline nicht gefunden.');
    }

    private function stage(Ctx $c): array
    {
        return $c->db()->one('SELECT * FROM pipeline_stages WHERE tenant_id = ? AND id = ?', [$c->tenantId(), (int)$c->req->input('stage_id')])
            ?? throw new HttpException(404, 'Phase nicht gefunden.');
    }

    private function stageInput(Ctx $c): array
    {
        $name = trim($c->req->input('name'));
        Support::required($name, 'Name');
        $kind = $c->req->input('kind', 'open');
        if (!isset(self::KINDS[$kind])) {
            throw new HttpException(422, 'Ungültige Art.');
        }
        $prob = $kind === 'won' ? 100 : ($kind === 'lost' ? 0 : max(0, min(99, (int)$c->req->input('probability'))));
        return ['name' => mb_substr($name, 0, 100), 'kind' => $kind, 'probability' => $prob];
    }
}
