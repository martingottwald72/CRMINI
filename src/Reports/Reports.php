<?php
declare(strict_types=1);

namespace App\Reports;

use App\Core\Ctx;
use App\Core\HttpException;
use App\Marketing\Campaigns;
use App\Sales\Contracts;
use App\Service\Surveys;

/**
 * Auswertungen für Marketing, Vertrieb, Service und Kundenpflege.
 * Jede Abfrage nutzt den Sichtbereich der Person (Authorizer::scopeSql) – Kennzahlen zeigen nie mehr, als die Person sehen darf.
 */
final class Reports
{
    public const NAMES = [
        'marketing' => 'Marketing: Kampagnen, Quellen, Einwilligungen',
        'sales' => 'Vertrieb: Pipeline, Prognose, Abschlussquote',
        'service' => 'Kundenservice: Tickets, SLA, Zufriedenheit',
        'customers' => 'Kundenpflege: Verträge, MRR, Verlängerungen, NPS',
        'activities' => 'Aktivitäten: offene und überfällige Aufgaben',
    ];

    public static function run(Ctx $c, string $name, array $opt = []): array
    {
        return match ($name) {
            'marketing' => self::marketing($c, $opt),
            'sales' => self::sales($c, $opt),
            'service' => self::service($c, $opt),
            'customers' => self::customers($c, $opt),
            'activities' => self::activities($c),
            default => throw new HttpException(404, 'Unbekannte Auswertung.'),
        };
    }

    /** Zeitraum (Standard: laufendes Jahr) als UTC-Grenzen. */
    public static function period(array $opt): array
    {
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $opt['from'] ?? '') ? $opt['from'] : gmdate('Y-01-01');
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $opt['to'] ?? '') ? $opt['to'] : gmdate('Y-12-31');
        return [$from, $to, $from . ' 00:00:00', $to . ' 23:59:59'];
    }

    public static function marketing(Ctx $c, array $opt = []): array
    {
        $db = $c->db();
        $tid = $c->tenantId();
        [$from, $to, $f, $t] = self::period($opt);
        [$cw, $cp] = $c->authz()->scopeSql('campaign', 'read', 'x');
        $campaigns = [];
        foreach ($db->all("SELECT x.* FROM campaigns x WHERE $cw ORDER BY COALESCE(x.start_date, x.created_at) DESC LIMIT 100", $cp) as $camp) {
            $s = Campaigns::stats($db, $tid, $camp, $c->authz()->scopeSql('opportunity', 'read', 'o'));
            $campaigns[] = ['id' => (int)$camp['id'], 'uuid' => $camp['uuid'], 'name' => $camp['name'], 'type' => $camp['type'], 'status' => $camp['status']] + $s;
        }
        [$lw, $lp] = $c->authz()->scopeSql('lead', 'read', 'x');
        $sources = $db->all("SELECT COALESCE(NULLIF(x.source, ''), 'unbekannt') AS source, COUNT(*) AS leads,
                SUM(CASE WHEN x.status = 'converted' THEN 1 ELSE 0 END) AS converted, ROUND(AVG(x.score)) AS avg_score
            FROM leads x WHERE $lw AND x.created_at BETWEEN ? AND ? GROUP BY COALESCE(NULLIF(x.source, ''), 'unbekannt') ORDER BY leads DESC", [...$lp, $f, $t]);
        foreach ($sources as &$s) {
            $s['conversion_rate'] = $s['leads'] ? (int)$s['converted'] / (int)$s['leads'] : null;
        }
        [$kw, $kp] = $c->authz()->scopeSql('contact', 'read', 'x');
        $consent = [];
        foreach ($db->all("SELECT x.email_consent AS k, COUNT(*) AS n FROM contacts x WHERE $kw GROUP BY x.email_consent", $kp) as $r) {
            $consent[$r['k']] = (int)$r['n'];
        }
        $lifecycle = [];
        foreach ($db->all("SELECT x.lifecycle_stage AS k, COUNT(*) AS n FROM contacts x WHERE $kw GROUP BY x.lifecycle_stage", $kp) as $r) {
            $lifecycle[$r['k']] = (int)$r['n'];
        }
        $newLeads = (int)$db->value("SELECT COUNT(*) FROM leads x WHERE $lw AND x.created_at BETWEEN ? AND ?", [...$lp, $f, $t]);
        $mql = (int)$db->value("SELECT COUNT(*) FROM contacts x WHERE $kw AND x.lifecycle_stage = 'mql'", $kp);
        $totals = ['budget_cents' => array_sum(array_column($campaigns, 'cost_cents')), 'won_cents' => array_sum(array_column($campaigns, 'won_cents')),
            'leads' => array_sum(array_column($campaigns, 'leads'))];
        $totals['roi'] = $totals['budget_cents'] > 0 ? ($totals['won_cents'] - $totals['budget_cents']) / $totals['budget_cents'] : null;
        return compact('from', 'to', 'campaigns', 'sources', 'consent', 'lifecycle', 'newLeads', 'mql', 'totals');
    }

    public static function sales(Ctx $c, array $opt = []): array
    {
        $db = $c->db();
        [$from, $to, $f, $t] = self::period($opt);
        [$w, $p] = $c->authz()->scopeSql('opportunity', 'read', 'x');
        $pipeline = $db->all("SELECT s.id, s.name, s.kind, s.probability, s.position, COUNT(x.id) AS n, COALESCE(SUM(x.amount_cents),0) AS amount,
                COALESCE(SUM(x.amount_cents * x.probability / 100),0) AS weighted
            FROM pipeline_stages s JOIN pipelines pl ON pl.tenant_id = s.tenant_id AND pl.id = s.pipeline_id AND pl.is_default = 1
            LEFT JOIN opportunities x ON x.stage_id = s.id AND $w
            WHERE s.tenant_id = ? GROUP BY s.id, s.name, s.kind, s.probability, s.position ORDER BY s.position", [...$p, $c->tenantId()]);
        $toInt = static fn(array $rows, array $cols) => array_map(static function (array $r) use ($cols) {
            foreach ($cols as $k) {
                $r[$k] = (int)round((float)($r[$k] ?? 0));
            }
            return $r;
        }, $rows);
        $pipeline = $toInt($pipeline, ['id', 'probability', 'position', 'n', 'amount', 'weighted']);
        $open = array_values(array_filter($pipeline, fn($s) => $s['kind'] === 'open'));
        $forecast = [];
        for ($i = 0; $i < 6; $i++) {
            $m = gmdate('Y-m', strtotime(gmdate('Y-m-01') . " +$i months"));
            $forecast[$m] = ['month' => $m, 'amount' => 0, 'weighted' => 0, 'n' => 0];
        }
        foreach ($db->all("SELECT SUBSTR(COALESCE(x.expected_close_date, ''), 1, 7) AS m, COUNT(*) AS n, SUM(x.amount_cents) AS amount, SUM(x.amount_cents * x.probability / 100) AS weighted
                FROM opportunities x JOIN pipeline_stages s ON s.tenant_id = x.tenant_id AND s.id = x.stage_id AND s.kind = 'open'
                WHERE $w AND x.expected_close_date IS NOT NULL GROUP BY SUBSTR(COALESCE(x.expected_close_date, ''), 1, 7)", $p) as $r) {
            if (isset($forecast[$r['m']])) {
                $forecast[$r['m']] = ['month' => $r['m'], 'amount' => (int)$r['amount'], 'weighted' => (int)round((float)$r['weighted']), 'n' => (int)$r['n']];
            }
        }
        $closed = $db->one("SELECT SUM(CASE WHEN s.kind = 'won' THEN 1 ELSE 0 END) AS won, SUM(CASE WHEN s.kind = 'lost' THEN 1 ELSE 0 END) AS lost,
                COALESCE(SUM(CASE WHEN s.kind = 'won' THEN x.amount_cents ELSE 0 END),0) AS won_amount
            FROM opportunities x JOIN pipeline_stages s ON s.tenant_id = x.tenant_id AND s.id = x.stage_id
            WHERE $w AND x.closed_at BETWEEN ? AND ?", [...$p, $f, $t]);
        $won = (int)$closed['won'];
        $lost = (int)$closed['lost'];
        $cycles = array_map(fn($r) => max(0, strtotime($r['closed_at']) - strtotime($r['created_at'])) / 86400,
            $db->all("SELECT x.created_at, x.closed_at FROM opportunities x JOIN pipeline_stages s ON s.tenant_id = x.tenant_id AND s.id = x.stage_id AND s.kind = 'won'
                WHERE $w AND x.closed_at BETWEEN ? AND ?", [...$p, $f, $t]));
        $byOwner = $db->all("SELECT u.id AS user_id, COALESCE(u.name, 'nicht zugewiesen') AS name,
                SUM(CASE WHEN s.kind = 'won' AND x.closed_at BETWEEN ? AND ? THEN x.amount_cents ELSE 0 END) AS won_amount,
                SUM(CASE WHEN s.kind = 'won' AND x.closed_at BETWEEN ? AND ? THEN 1 ELSE 0 END) AS won_n,
                SUM(CASE WHEN s.kind = 'open' THEN x.amount_cents ELSE 0 END) AS open_amount,
                SUM(CASE WHEN s.kind = 'open' THEN x.amount_cents * x.probability / 100 ELSE 0 END) AS weighted
            FROM opportunities x JOIN pipeline_stages s ON s.tenant_id = x.tenant_id AND s.id = x.stage_id LEFT JOIN users u ON u.id = x.owner_user_id
            WHERE $w GROUP BY u.id, u.name ORDER BY won_amount DESC", [$f, $t, $f, $t, ...$p]);
        $targets = [];
        foreach ($db->all('SELECT user_id, SUM(amount_cents) AS amount FROM sales_targets WHERE tenant_id = ? AND period BETWEEN ? AND ? GROUP BY user_id',
                     [$c->tenantId(), substr($from, 0, 7), substr($to, 0, 7)]) as $r) {
            $targets[(int)$r['user_id']] = (int)$r['amount'];
        }
        $byOwner = $toInt($byOwner, ['won_amount', 'won_n', 'open_amount', 'weighted']);
        foreach ($byOwner as &$o) {
            $o['target'] = $targets[(int)$o['user_id']] ?? null;
            $o['attainment'] = $o['target'] ? (int)$o['won_amount'] / $o['target'] : null;
        }
        unset($o);
        $lostReasons = $db->all("SELECT COALESCE(x.lost_reason, '–') AS reason, COUNT(*) AS n, SUM(x.amount_cents) AS amount FROM opportunities x
            JOIN pipeline_stages s ON s.tenant_id = x.tenant_id AND s.id = x.stage_id AND s.kind = 'lost' WHERE $w AND x.closed_at BETWEEN ? AND ?
            GROUP BY COALESCE(x.lost_reason, '–') ORDER BY n DESC LIMIT 10", [...$p, $f, $t]);
        [$qw, $qp] = $c->authz()->scopeSql('quote', 'read', 'x');
        $quotes = $db->one("SELECT COUNT(*) AS n, SUM(CASE WHEN x.status = 'accepted' THEN 1 ELSE 0 END) AS accepted,
                SUM(CASE WHEN x.status = 'rejected' THEN 1 ELSE 0 END) AS rejected, SUM(CASE WHEN x.status IN ('draft','sent') THEN 1 ELSE 0 END) AS open,
                AVG(x.current_version) AS avg_versions FROM quotes x WHERE $qw AND x.created_at BETWEEN ? AND ?", [...$qp, $f, $t]);
        $decided = (int)$quotes['accepted'] + (int)$quotes['rejected'];
        $stale = (int)$db->value("SELECT COUNT(*) FROM opportunities x JOIN pipeline_stages s ON s.tenant_id = x.tenant_id AND s.id = x.stage_id AND s.kind = 'open'
            WHERE $w AND (x.next_action_at IS NULL OR x.next_action_at < ?)", [...$p, utc_now()]);
        return [
            'from' => $from, 'to' => $to, 'pipeline' => $pipeline,
            'open_amount' => array_sum(array_column($open, 'amount')), 'weighted_amount' => (int)array_sum(array_column($open, 'weighted')),
            'open_count' => array_sum(array_column($open, 'n')), 'forecast' => array_values($forecast),
            'won' => $won, 'lost' => $lost, 'won_amount' => (int)$closed['won_amount'], 'win_rate' => ($won + $lost) ? $won / ($won + $lost) : null,
            'avg_deal' => $won ? intdiv((int)$closed['won_amount'], $won) : null,
            'avg_cycle_days' => $cycles ? round(array_sum($cycles) / count($cycles), 1) : null,
            'by_owner' => $byOwner, 'lost_reasons' => $lostReasons,
            'quotes' => ['n' => (int)$quotes['n'], 'accepted' => (int)$quotes['accepted'], 'rejected' => (int)$quotes['rejected'], 'open' => (int)$quotes['open'],
                'acceptance_rate' => $decided ? (int)$quotes['accepted'] / $decided : null, 'avg_versions' => $quotes['avg_versions'] !== null ? round((float)$quotes['avg_versions'], 1) : null],
            'without_next_action' => $stale,
        ];
    }

    public static function service(Ctx $c, array $opt = []): array
    {
        $db = $c->db();
        [$from, $to, $f, $t] = self::period($opt);
        [$w, $p] = $c->authz()->scopeSql('case', 'read', 'x');
        $byStatus = [];
        foreach ($db->all("SELECT x.status AS k, COUNT(*) AS n FROM cases x WHERE $w GROUP BY x.status", $p) as $r) {
            $byStatus[$r['k']] = (int)$r['n'];
        }
        $openWhere = "$w AND x.status IN ('new','open','pending')";
        $byPriority = [];
        foreach ($db->all("SELECT x.priority AS k, COUNT(*) AS n FROM cases x WHERE $openWhere GROUP BY x.priority", $p) as $r) {
            $byPriority[$r['k']] = (int)$r['n'];
        }
        $byArea = $db->all("SELECT COALESCE(a.name, 'ohne Bereich') AS area, COUNT(*) AS n,
                SUM(CASE WHEN x.status IN ('new','open','pending') THEN 1 ELSE 0 END) AS open
            FROM cases x LEFT JOIN areas a ON a.tenant_id = x.tenant_id AND a.id = x.area_id WHERE $w AND x.created_at BETWEEN ? AND ?
            GROUP BY COALESCE(a.name, 'ohne Bereich') ORDER BY n DESC", [...$p, $f, $t]);
        $byAssignee = $db->all("SELECT COALESCE(u.name, 'nicht zugewiesen') AS name, COUNT(*) AS open,
                SUM(CASE WHEN x.sla_breached = 1 THEN 1 ELSE 0 END) AS breached
            FROM cases x LEFT JOIN users u ON u.id = x.assignee_user_id WHERE $openWhere GROUP BY COALESCE(u.name, 'nicht zugewiesen') ORDER BY open DESC", $p);
        $period = $db->all("SELECT x.created_at, x.first_responded_at, x.resolved_at, x.first_response_due_at, x.resolution_due_at, x.sla_breached, x.csat_score
            FROM cases x WHERE $w AND x.created_at BETWEEN ? AND ?", [...$p, $f, $t]);
        $resp = $res = [];
        $slaOk = $slaN = 0;
        $csat = [];
        foreach ($period as $r) {
            if ($r['first_responded_at']) {
                $resp[] = (strtotime($r['first_responded_at']) - strtotime($r['created_at'])) / 60;
            }
            if ($r['resolved_at']) {
                $res[] = (strtotime($r['resolved_at']) - strtotime($r['created_at'])) / 3600;
                $slaN++;
                $ok = !$r['sla_breached'] && (!$r['resolution_due_at'] || $r['resolved_at'] <= $r['resolution_due_at']);
                $slaOk += $ok ? 1 : 0;
            }
            if ($r['csat_score'] !== null) {
                $csat[] = (int)$r['csat_score'];
            }
        }
        $now = time();
        $aging = ['< 1 Tag' => 0, '1–3 Tage' => 0, '3–7 Tage' => 0, '> 7 Tage' => 0];
        foreach ($db->all("SELECT x.created_at FROM cases x WHERE $openWhere", $p) as $r) {
            $d = ($now - strtotime($r['created_at'] . ' UTC')) / 86400;
            $aging[$d < 1 ? '< 1 Tag' : ($d < 3 ? '1–3 Tage' : ($d < 7 ? '3–7 Tage' : '> 7 Tage'))]++;
        }
        // offene Tickets mit überschrittener Lösungsfrist, überschrittener Erstreaktionsfrist (noch keine Antwort) oder markiertem SLA-Verstoß
        $nowUtc = utc_now();
        $overdue = (int)$db->value("SELECT COUNT(*) FROM cases x WHERE $openWhere AND (x.resolution_due_at < ? OR (x.first_responded_at IS NULL AND x.first_response_due_at < ?) OR x.sla_breached = 1)",
            [...$p, $nowUtc, $nowUtc]);
        [$kw, $kp] = $c->authz()->scopeSql('kb', 'read', 'x');
        $kb = $db->all("SELECT x.id, x.title, x.views, x.helpful_yes, x.helpful_no FROM kb_articles x WHERE $kw AND x.status = 'published' ORDER BY x.views DESC LIMIT 5", $kp);
        return [
            'from' => $from, 'to' => $to, 'by_status' => $byStatus, 'by_priority' => $byPriority, 'by_area' => $byArea, 'by_assignee' => $byAssignee,
            'open' => array_sum(array_intersect_key($byStatus, array_flip(['new', 'open', 'pending']))), 'overdue' => $overdue,
            'created' => count($period), 'resolved' => $slaN,
            'avg_first_response_min' => $resp ? (int)round(array_sum($resp) / count($resp)) : null,
            'avg_resolution_h' => $res ? round(array_sum($res) / count($res), 1) : null,
            'sla_compliance' => $slaN ? $slaOk / $slaN : null,
            'csat_avg' => $csat ? round(array_sum($csat) / count($csat), 2) : null, 'csat_n' => count($csat),
            'aging' => $aging, 'top_kb' => $kb,
        ];
    }

    public static function customers(Ctx $c, array $opt = []): array
    {
        $db = $c->db();
        $tid = $c->tenantId();
        [$w, $p] = $c->authz()->scopeSql('contract', 'read', 'x');
        $active = $db->all("SELECT x.*, co.name AS company_name FROM contracts x LEFT JOIN companies co ON co.tenant_id = x.tenant_id AND co.id = x.company_id
            WHERE $w AND x.status IN ('active','notice_given')", $p);
        $mrr = array_sum(array_map([Contracts::class, 'mrr'], array_filter($active, fn($x) => $x['status'] === 'active')));
        $in90 = gmdate('Y-m-d', time() + 90 * 86400);
        $renewals = array_values(array_filter($active, fn($x) => $x['end_date'] && $x['end_date'] <= $in90));
        usort($renewals, fn($a, $b) => strcmp($a['end_date'], $b['end_date']));
        $renewals = array_map(fn($x) => ['id' => (int)$x['id'], 'number' => $x['number'], 'title' => $x['title'], 'company' => $x['company_name'],
            'end_date' => $x['end_date'], 'notice_deadline' => Contracts::noticeDeadline($x), 'status' => $x['status'], 'auto_renew' => (int)$x['auto_renew'],
            'mrr' => Contracts::mrr($x)], $renewals);
        $yearAgo = gmdate('Y-m-d H:i:s', time() - 365 * 86400);
        $churned = $db->all("SELECT x.* FROM contracts x WHERE $w AND x.status IN ('cancelled','expired','notice_given') AND x.cancelled_at >= ?", [...$p, $yearAgo]);
        $startBase = (int)$db->value("SELECT COUNT(*) FROM contracts x WHERE $w AND x.start_date <= ?", [...$p, gmdate('Y-m-d', time() - 365 * 86400)]);
        $churnedMrr = array_sum(array_map([Contracts::class, 'mrr'], $churned));
        [$sw, $sp] = $c->authz()->scopeSql('contact', 'read', 'k');
        $nps = array_map('intval', array_column($db->all("SELECT r.score FROM survey_responses r JOIN contacts k ON k.tenant_id = r.tenant_id AND k.id = r.contact_id
            WHERE r.tenant_id = ? AND r.type = 'nps' AND r.score IS NOT NULL AND r.answered_at >= ? AND $sw", [$tid, $yearAgo, ...$sp]), 'score'));
        [$ow, $op] = $c->authz()->scopeSql('opportunity', 'read', 'x');
        [$cw, $cp] = $c->authz()->scopeSql('company', 'read', 'co');
        $won = $db->all("SELECT co.id, co.name, SUM(x.amount_cents) AS revenue, COUNT(*) AS deals FROM opportunities x
            JOIN pipeline_stages s ON s.tenant_id = x.tenant_id AND s.id = x.stage_id AND s.kind = 'won'
            JOIN companies co ON co.tenant_id = x.tenant_id AND co.id = x.company_id AND $cw
            WHERE $ow GROUP BY co.id, co.name", [...$cp, ...$op]);
        // Kundenwert = gewonnene Chancen + bisher erzielter Vertragsumsatz (MRR × abgelaufene Monate), nur sichtbare Verträge
        [$xw, $xp] = $c->authz()->scopeSql('contract', 'read', 'x');
        $byCo = [];
        foreach ($won as $r) {
            $byCo[(int)$r['id']] = ['id' => (int)$r['id'], 'name' => $r['name'], 'revenue' => (int)$r['revenue'], 'deals' => (int)$r['deals'], 'contract_revenue' => 0];
        }
        $today = new \DateTimeImmutable(gmdate('Y-m-d'));
        foreach ($db->all("SELECT x.*, co.name AS company_name FROM contracts x JOIN companies co ON co.tenant_id = x.tenant_id AND co.id = x.company_id AND $cw
                           WHERE $xw AND x.status <> 'draft' AND x.start_date IS NOT NULL", [...$cp, ...$xp]) as $x) {
            $end = min($today, new \DateTimeImmutable($x['end_date'] && $x['status'] !== 'active' ? $x['end_date'] : $today->format('Y-m-d')));
            $diff = (new \DateTimeImmutable($x['start_date']))->diff($end);
            $months = $diff->invert ? 0 : $diff->y * 12 + $diff->m + ($diff->d > 0 ? 1 : 0);
            $cid = (int)$x['company_id'];
            $byCo[$cid] ??= ['id' => $cid, 'name' => $x['company_name'], 'revenue' => 0, 'deals' => 0, 'contract_revenue' => 0];
            $byCo[$cid]['contract_revenue'] += Contracts::mrr($x) * $months;
        }
        foreach ($byCo as &$r) {
            $r['clv'] = $r['revenue'] + $r['contract_revenue'];
        }
        unset($r);
        usort($byCo, fn($a, $b) => $b['clv'] <=> $a['clv']);
        $top = array_slice($byCo, 0, 10);
        // Gefährdete Kunden: gekündigt, kritische Bewertung oder offene dringende Tickets
        // Jede Teilzahl nur aus dem eigenen Sichtbereich (Tickets, Verträge, Bewertungen sichtbarer Kontakte)
        [$csw, $csp] = $c->authz()->scopeSql('case', 'read', 'cs');
        [$ctw, $ctp] = $c->authz()->scopeSql('contract', 'read', 'ct');
        [$kw, $kp] = $c->authz()->scopeSql('contact', 'read', 'rk');
        $risk = $db->all("SELECT co.id, co.name,
                (SELECT COUNT(*) FROM cases cs WHERE cs.tenant_id = co.tenant_id AND cs.company_id = co.id AND cs.deleted_at IS NULL AND cs.status IN ('new','open','pending') AND cs.priority IN ('high','urgent') AND $csw) AS urgent_cases,
                (SELECT MIN(r.score) FROM survey_responses r JOIN contacts rk ON rk.tenant_id = r.tenant_id AND rk.id = r.contact_id
                    WHERE r.tenant_id = co.tenant_id AND r.company_id = co.id AND r.type = 'nps' AND r.answered_at >= ? AND $kw) AS min_nps,
                (SELECT COUNT(*) FROM contracts ct WHERE ct.tenant_id = co.tenant_id AND ct.company_id = co.id AND ct.deleted_at IS NULL AND ct.status = 'notice_given' AND $ctw) AS notice
            FROM companies co WHERE $cw AND co.customer_status = 'customer'", [...$csp, $yearAgo, ...$kp, ...$ctp, ...$cp]);
        $risk = array_values(array_filter($risk, fn($r) => (int)$r['urgent_cases'] > 0 || (int)$r['notice'] > 0 || ($r['min_nps'] !== null && (int)$r['min_nps'] <= 6)));
        $customers = (int)$db->value("SELECT COUNT(*) FROM companies co WHERE $cw AND co.customer_status = 'customer'", $cp);
        [$pw, $pp] = $c->authz()->scopeSql('project', 'read', 'x');
        $feedback = $db->one("SELECT AVG(x.feedback_score) AS avg, COUNT(x.feedback_score) AS n FROM projects x WHERE $pw", $pp);
        return [
            'customers' => $customers, 'active_contracts' => count(array_filter($active, fn($x) => $x['status'] === 'active')),
            'mrr' => $mrr, 'arr' => $mrr * 12, 'renewals_90d' => $renewals,
            'churned_12m' => count($churned), 'churned_mrr' => $churnedMrr, 'churn_rate' => ($den = max($startBase, count($active) + count($churned))) ? count($churned) / $den : null,
            'nps' => Surveys::nps($nps), 'nps_n' => count($nps), 'top_customers' => $top, 'at_risk' => $risk,
            'project_feedback_avg' => $feedback['avg'] !== null ? round((float)$feedback['avg'], 1) : null, 'project_feedback_n' => (int)$feedback['n'],
        ];
    }

    public static function activities(Ctx $c): array
    {
        [$w, $p] = $c->authz()->scopeSql('activity', 'read', 'x');
        $rows = $c->db()->all("SELECT COALESCE(u.name, 'nicht zugewiesen') AS name, COUNT(*) AS open,
                SUM(CASE WHEN x.due_at < ? THEN 1 ELSE 0 END) AS overdue
            FROM activities x LEFT JOIN users u ON u.id = x.assignee_user_id
            WHERE $w AND x.done_at IS NULL AND x.type IN ('task','call','meeting') GROUP BY COALESCE(u.name, 'nicht zugewiesen') ORDER BY overdue DESC, open DESC", [utc_now(), ...$p]);
        $done = (int)$c->db()->value("SELECT COUNT(*) FROM activities x WHERE $w AND x.done_at >= ? AND x.type <> 'system'", [...$p, gmdate('Y-m-d H:i:s', time() - 30 * 86400)]);
        return ['by_assignee' => $rows, 'done_30d' => $done];
    }
}
