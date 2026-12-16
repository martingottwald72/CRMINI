<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Ctx;
use App\Core\Response;

final class DashboardController
{
    public function index(Ctx $c): Response
    {
        $db = $c->db();
        $a = $c->authz();
        $tz = new \DateTimeZone($c->tz());
        $startToday = (new \DateTimeImmutable('today', $tz))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $endToday = (new \DateTimeImmutable('tomorrow', $tz))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $in7 = (new \DateTimeImmutable('tomorrow +7 days', $tz))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');

        $tasks = ['overdue' => [], 'today' => [], 'upcoming' => [], 'unassigned' => []];
        if ($a->scope('activity', 'read') > 0) {
            [$w, $p] = $a->scopeSql('activity', 'read', 'a');
            $mine = "$w AND " . ActivityController::PLANNED . " AND a.done_at IS NULL AND a.assignee_user_id = ?";
            $tasks['overdue'] = $db->all(ActivityController::listSql("$mine AND a.due_at < ?") . ' ORDER BY a.due_at', [...$p, $c->userId(), $startToday]);
            $tasks['today'] = $db->all(ActivityController::listSql("$mine AND a.due_at >= ? AND a.due_at < ?") . ' ORDER BY a.due_at', [...$p, $c->userId(), $startToday, $endToday]);
            $tasks['upcoming'] = $db->all(ActivityController::listSql("$mine AND (a.due_at >= ? AND a.due_at < ? OR a.due_at IS NULL)") . ' ORDER BY a.due_at LIMIT 20', [...$p, $c->userId(), $endToday, $in7]);
            if ($a->scope('activity', 'assign') > 0) {
                $tasks['unassigned'] = $db->all(ActivityController::listSql("$w AND " . ActivityController::PLANNED . " AND a.done_at IS NULL AND a.assignee_user_id IS NULL") . ' ORDER BY a.due_at LIMIT 20', $p);
            }
        }
        $stale = [];
        if ($a->scope('opportunity', 'read') > 0) {
            [$w, $p] = $a->scopeSql('opportunity', 'read', 'x');
            $stale = $db->all(
                "SELECT x.id, x.title, x.amount_cents, x.currency, co.name AS company_name, s.name AS stage_name
                 FROM opportunities x JOIN pipeline_stages s ON s.tenant_id = x.tenant_id AND s.id = x.stage_id
                 LEFT JOIN companies co ON co.tenant_id = x.tenant_id AND co.id = x.company_id
                 WHERE $w AND s.kind = 'open' AND (x.next_action IS NULL OR x.next_action_at IS NULL OR x.next_action_at < ?)
                 ORDER BY x.updated_at LIMIT 10", [...$p, $startToday]
            );
        }
        $newLeads = 0;
        if ($a->scope('lead', 'read') > 0) {
            [$w, $p] = $a->scopeSql('lead', 'read', 'x');
            $newLeads = (int)$db->value("SELECT COUNT(*) FROM leads x WHERE $w AND x.status = 'new'", $p);
        }
        // Projekte, die in ≤ 30 Tagen enden und keine offene Aufgabe ab Projektende-30 haben (Kundenpflege-Hinweis)
        $ending = [];
        if ($a->scope('project', 'read') > 0) {
            [$w, $p] = $a->scopeSql('project', 'read', 'x');
            [$ew, $ep] = ProjectController::endingWithoutFollowUp('x');
            $ending = $db->all(
                "SELECT x.id, x.title, x.end_date, co.name AS company_name FROM projects x
                 LEFT JOIN companies co ON co.tenant_id = x.tenant_id AND co.id = x.company_id AND co.deleted_at IS NULL
                 WHERE $w AND $ew ORDER BY x.end_date LIMIT 10", [...$p, ...$ep]
            );
        }
        // Vollausbau: Service, Marketing, Kundenpflege auf einen Blick (je im Sichtbereich)
        $extra = ['myCases' => null, 'breached' => null, 'activeCampaigns' => null, 'renewals' => null];
        if ($a->scope('case', 'read') > 0) {
            [$w, $p] = $a->scopeSql('case', 'read', 'x');
            $extra['myCases'] = (int)$db->value("SELECT COUNT(*) FROM cases x WHERE $w AND x.assignee_user_id = ? AND x.status IN ('new','open','pending')", [...$p, $c->userId()]);
            $extra['breached'] = (int)$db->value("SELECT COUNT(*) FROM cases x WHERE $w AND x.sla_breached = 1 AND x.status IN ('new','open','pending')", $p);
        }
        if ($a->scope('campaign', 'read') > 0) {
            [$w, $p] = $a->scopeSql('campaign', 'read', 'x');
            $extra['activeCampaigns'] = (int)$db->value("SELECT COUNT(*) FROM campaigns x WHERE $w AND x.status = 'active'", $p);
        }
        if ($a->scope('contract', 'read') > 0) {
            [$w, $p] = $a->scopeSql('contract', 'read', 'x');
            $extra['renewals'] = (int)$db->value("SELECT COUNT(*) FROM contracts x WHERE $w AND x.status = 'active' AND x.end_date IS NOT NULL AND x.end_date <= ?", [...$p, gmdate('Y-m-d', time() + 90 * 86400)]);
        }
        return $c->render('crm/dashboard', ['title' => 'Start', 'tasks' => $tasks, 'stale' => $stale, 'newLeads' => $newLeads, 'ending' => $ending] + $extra);
    }
}
