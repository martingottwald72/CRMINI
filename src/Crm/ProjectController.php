<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Ctx;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Response;

/** Beratungsprojekte mit Meilensteinen, Abschluss, Feedback und Folgegeschäft. */
final class ProjectController
{
    /**
     * SQL-Bedingung „Projekt endet in ≤ 30 Tagen und hat keine geplante Wiedervorlage“.
     * Als Wiedervorlage zählt jede offene, künftige Projektaufgabe außer den automatischen Übergabeaufgaben.
     * @return array{0:string,1:array}
     */
    public static function endingWithoutFollowUp(string $alias): array
    {
        $handover = array_column(OrderController::HANDOVER_TASKS, 0);
        return ["$alias.status IN ('planned','active','on_hold') AND $alias.end_date IS NOT NULL AND $alias.end_date <= ?
                 AND NOT EXISTS (SELECT 1 FROM activities t WHERE t.tenant_id = $alias.tenant_id AND t.project_id = $alias.id AND t.type = 'task'
                     AND t.done_at IS NULL AND t.deleted_at IS NULL AND t.due_at >= ? AND t.subject NOT IN (" . \App\Core\Db::placeholders(count($handover)) . '))',
            [gmdate('Y-m-d', time() + 30 * 86400), gmdate('Y-m-d 00:00:00'), ...$handover]];
    }

    public const STATUS = ['planned' => 'Geplant', 'active' => 'Aktiv', 'on_hold' => 'Pausiert', 'completed' => 'Abgeschlossen', 'cancelled' => 'Abgebrochen'];

    public function index(Ctx $c): Response
    {
        [$w, $p] = $c->authz()->scopeSql('project', 'read', 'x');
        $view = $c->req->q('view', 'open');
        if ($view === 'ending') {
            [$ew, $ep] = self::endingWithoutFollowUp('x');
            $w .= " AND $ew";
            array_push($p, ...$ep);
        } elseif ($view === 'done') {
            $w .= " AND x.status IN ('completed','cancelled')";
        } else {
            $view = 'open';
            $w .= " AND x.status IN ('planned','active','on_hold')";
        }
        $rows = $c->db()->all(
            "SELECT x.*, co.name AS company_name, u.name AS owner_name,
               (SELECT COUNT(*) FROM milestones m WHERE m.tenant_id = x.tenant_id AND m.project_id = x.id) AS ms_total,
               (SELECT COUNT(*) FROM milestones m WHERE m.tenant_id = x.tenant_id AND m.project_id = x.id AND m.done_at IS NOT NULL) AS ms_done,
               (SELECT COUNT(*) FROM activities a WHERE a.tenant_id = x.tenant_id AND a.project_id = x.id AND a.type = 'task' AND a.done_at IS NULL AND a.deleted_at IS NULL) AS open_tasks
             FROM projects x
             LEFT JOIN companies co ON co.tenant_id = x.tenant_id AND co.id = x.company_id AND co.deleted_at IS NULL
             LEFT JOIN users u ON u.id = x.owner_user_id
             WHERE $w ORDER BY CASE WHEN x.end_date IS NULL THEN 1 ELSE 0 END, x.end_date LIMIT 500", $p
        );
        return $c->render('crm/projects/index', ['title' => 'Beratungsprojekte', 'rows' => $rows, 'view' => $view]);
    }

    public function show(Ctx $c, ?string $error = null): Response
    {
        $pr = $c->authz()->find('project', $c->id());
        $db = $c->db();
        $tid = $c->tenantId();
        [$wor, $por] = $c->authz()->scopeSql('order', 'read', 'x');
        $order = $db->one("SELECT x.id, x.number, x.opportunity_id FROM orders x WHERE $wor AND x.id = ?", [...$por, $pr['order_id']]);
        [$wco, $pco] = $c->authz()->scopeSql('company', 'read', 'x');
        [$wo, $po] = $c->authz()->scopeSql('opportunity', 'read', 'x');
        return $c->render('crm/projects/show', [
            'title' => $pr['title'], 'pr' => $pr, 'order' => $order, 'error' => $error,
            'company' => $pr['company_id'] ? $db->value("SELECT x.name FROM companies x WHERE $wco AND x.id = ?", [...$pco, $pr['company_id']]) : null,
            'owner' => $pr['owner_user_id'] ? $db->value('SELECT name FROM users WHERE id = ?', [$pr['owner_user_id']]) : null,
            'milestones' => $db->all('SELECT * FROM milestones WHERE tenant_id = ? AND project_id = ? ORDER BY position, due_date, id', [$tid, $pr['id']]),
            'followups' => $db->all("SELECT x.id, x.title FROM opportunities x WHERE $wo AND x.source_project_id = ?", [...$po, $pr['id']]),
            'timeline' => Support::timeline($c, 'project_id', (int)$pr['id']),
            'refs' => ['project_id' => $pr['id'], 'company_id' => $pr['company_id']], 'members' => Support::members($c),
            'canEdit' => $c->authz()->can('project', 'update', $pr),
        ], $error ? 422 : 200);
    }

    public function edit(Ctx $c, ?array $override = null, ?string $error = null): Response
    {
        $pr = $c->authz()->find('project', $c->id(), 'update');
        return $c->render('crm/projects/form', ['title' => 'Projekt bearbeiten', 'row' => ($override ?? []) + $pr, 'error' => $error,
            'members' => Support::members($c), 'teams' => Support::teams($c), 'canAssign' => $c->authz()->can('project', 'assign', $pr)], $error ? 422 : 200);
    }

    public function update(Ctx $c): Response
    {
        $pr = $c->authz()->find('project', $c->id(), 'update');
        return Support::form($c, function () use ($c, $pr) {
            $title = $c->req->input('title');
            Support::required($title, 'Titel');
            $status = $c->req->input('status');
            if (!isset(self::STATUS[$status])) {
                throw new HttpException(422, 'Unbekannter Projektstatus.');
            }
            $start = Support::optionalDate($c->req->input('start_date'), 'Start');
            $end = Support::optionalDate($c->req->input('end_date'), 'Ende');
            if ($start && $end && $end < $start) {
                throw new HttpException(422, 'Das Projektende liegt vor dem Start.');
            }
            $data = ['title' => mb_substr($title, 0, 190), 'scope_text' => Support::str($c, 'scope_text', 20000),
                'start_date' => $start, 'end_date' => $end, 'status' => $status,
                'completed_at' => $status === 'completed' ? ($pr['completed_at'] ?? utc_now()) : null,
            ] + Support::ownership($c, 'project', $pr);
            if (!Support::updateVersioned($c, 'projects', $pr, $data)) {
                return $this->edit($c, null, 'Das Projekt wurde zwischenzeitlich geändert. Bitte prüfen und erneut speichern.');
            }
            if ($status !== $pr['status']) {
                Support::history($c, ['project_id' => $pr['id'], 'company_id' => $pr['company_id']], 'Projektstatus: ' . self::STATUS[$pr['status']] . ' → ' . self::STATUS[$status]);
            }
            Support::audit($c, 'project.updated', 'project', (int)$pr['id']);
            if ($status === 'completed' && $pr['status'] !== 'completed') {
                \App\Workflow\Events::emit($c->db(), $c->tenantId(), $c->userId(), 'project.completed', 'project', (int)$pr['id']);
            }
            $c->flash('success', $status === 'completed' && $pr['status'] !== 'completed'
                ? 'Projekt abgeschlossen. Planen Sie jetzt Abschlussgespräch, Feedback und Wiedervorlage.' : 'Änderungen gespeichert.');
            return $c->redirect($c->t('/projects/' . $pr['id']));
        }, fn($err) => $this->edit($c, $c->req->post, $err));
    }

    public function addMilestone(Ctx $c): Response
    {
        $pr = $c->authz()->find('project', $c->id(), 'update');
        $title = $c->req->input('title');
        if ($title === '') {
            return $this->show($c, 'Bitte einen Titel für den Meilenstein angeben.');
        }
        try {
            $due = Support::optionalDate($c->req->input('due_date'), 'Fälligkeit');
        } catch (HttpException $e) {
            return $this->show($c, $e->getMessage());
        }
        $pos = (int)$c->db()->value('SELECT COALESCE(MAX(position), 0) FROM milestones WHERE tenant_id = ? AND project_id = ?', [$c->tenantId(), $pr['id']]) + 1;
        $c->db()->insert('milestones', ['tenant_id' => $c->tenantId(), 'project_id' => (int)$pr['id'], 'title' => mb_substr($title, 0, 190),
            'due_date' => $due, 'position' => $pos, 'created_at' => utc_now()]);
        $c->flash('success', 'Meilenstein hinzugefügt.');
        return $c->redirect($c->t('/projects/' . $pr['id']) . '#meilensteine');
    }

    public function milestoneDone(Ctx $c): Response
    {
        $pr = $c->authz()->find('project', $c->id(), 'update');
        $n = $c->db()->run('UPDATE milestones SET done_at = ? WHERE tenant_id = ? AND project_id = ? AND id = ? AND done_at IS NULL',
            [utc_now(), $c->tenantId(), $pr['id'], $c->id('mid')])->rowCount();
        if ($n === 1) {
            $title = $c->db()->value('SELECT title FROM milestones WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $c->id('mid')]);
            Support::history($c, ['project_id' => $pr['id'], 'company_id' => $pr['company_id']], 'Meilenstein erreicht: ' . $title);
        } elseif (!$c->db()->value('SELECT 1 FROM milestones WHERE tenant_id = ? AND project_id = ? AND id = ?', [$c->tenantId(), $pr['id'], $c->id('mid')])) {
            throw new HttpException(404, 'Meilenstein nicht gefunden.');
        }
        $c->flash('success', 'Meilenstein erledigt.');
        return $c->redirect($c->t('/projects/' . $pr['id']) . '#meilensteine');
    }

    public function feedback(Ctx $c): Response
    {
        $pr = $c->authz()->find('project', $c->id(), 'update');
        $score = $c->req->input('feedback_score');
        if (!in_array($score, ['1', '2', '3', '4', '5'], true)) {
            return $this->show($c, 'Bitte eine Bewertung von 1 bis 5 wählen.');
        }
        $c->db()->run('UPDATE projects SET feedback_score = ?, feedback_text = ?, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ?',
            [(int)$score, Support::str($c, 'feedback_text', 5000), utc_now(), $c->tenantId(), $pr['id']]);
        Support::history($c, ['project_id' => $pr['id'], 'company_id' => $pr['company_id']], "Kundenfeedback erfasst ($score/5)");
        Support::audit($c, 'project.feedback', 'project', (int)$pr['id']);
        $c->flash('success', 'Feedback gespeichert.');
        return $c->redirect($c->t('/projects/' . $pr['id']));
    }

    /** Verlängerung / Folgechance: neue Chance mit Bezug zum Projekt. */
    public function followUp(Ctx $c): Response
    {
        $pr = $c->authz()->find('project', $c->id());
        $c->authz()->require('opportunity.create');
        $title = $c->req->input('title') ?: 'Folgeprojekt: ' . $pr['title'];
        $tid = $c->tenantId();
        $id = $c->db()->tx(function (Db $db) use ($c, $pr, $title, $tid): int {
            $stage = $db->one("SELECT s.* FROM pipeline_stages s JOIN pipelines p ON p.tenant_id = s.tenant_id AND p.id = s.pipeline_id
                               WHERE s.tenant_id = ? AND p.is_default = 1 AND s.kind = 'open' ORDER BY s.position LIMIT 1", [$tid]);
            $now = utc_now();
            $id = $db->insert('opportunities', [
                'tenant_id' => $tid, 'title' => mb_substr($title, 0, 190), 'company_id' => $pr['company_id'],
                'source_project_id' => (int)$pr['id'], 'pipeline_id' => $stage['pipeline_id'], 'stage_id' => $stage['id'],
                'probability' => $stage['probability'], 'currency' => 'EUR', 'owner_user_id' => $c->userId(),
                'team_id' => $pr['team_id'] ?? Support::defaultTeam($c), 'created_at' => $now, 'updated_at' => $now,
            ]);
            Support::history($c, ['project_id' => $pr['id'], 'opportunity_id' => $id, 'company_id' => $pr['company_id']], 'Folgechance angelegt');
            return $id;
        });
        Support::audit($c, 'opportunity.created', 'opportunity', $id, ['source_project_id' => (int)$pr['id']]);
        $c->flash('success', 'Folgechance angelegt. Ergänzen Sie Wert und nächsten Schritt.');
        return $c->redirect($c->t("/opportunities/$id"));
    }
}
