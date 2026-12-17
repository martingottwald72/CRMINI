<?php
declare(strict_types=1);

namespace App\Ops;

use App\Core\Db;
use App\Core\Mailer;
use App\Marketing\Campaigns;
use App\Marketing\Messages;
use App\Sales\Contracts;
use App\Service\Cases;
use App\Workflow\Engine;
use App\Workflow\Events;

/**
 * Zeitgesteuerte Abläufe (Cronjob alle 5–15 Minuten: `php bin/console tick`).
 * Exklusiv über die Tabelle locks; jeder Teil ist idempotent und begrenzt.
 */
final class Tick
{
    public static function run(Db $db, Mailer $mailer, array $cfg): array
    {
        $now = time();
        $lock = $db->value("SELECT acquired_at FROM locks WHERE name = 'tick'");
        if ($lock && strtotime($lock . ' UTC') > $now - 600) {
            return ['skipped' => 'läuft bereits'];
        }
        $db->run("DELETE FROM locks WHERE name = 'tick'");
        $db->run("INSERT INTO locks (name, acquired_at) VALUES ('tick', ?)", [utc_now()]);
        try {
            $out = [];
            $out['time_triggers'] = self::timeTriggers($db);
            $out['workflow_queue'] = (new Engine($db))->processQueue();
            $out['campaign_auto_enroll'] = Campaigns::autoEnroll($db);
            $out['campaign_steps'] = Campaigns::processDue($db);
            $out['service_mailboxes'] = \App\Service\Mailboxes::fetchDue($db, $mailer, $cfg);
            $out['sla_breaches'] = Cases::checkSla($db);
            $out['contracts'] = Contracts::daily($db);
            $out['newsletters'] = \App\Marketing\Newsletters::processDue($db);
            $out['mail'] = Messages::dispatch($db, $mailer, (string)$cfg['url'], max(1, (int)($cfg['mail']['batch'] ?? 100)), null, (string)$cfg['storage']);
            $out['newsletters']['finished'] += \App\Marketing\Newsletters::processDue($db, 0)['finished'];
            $pruneBefore = gmdate('Y-m-d H:i:s', $now - 90 * 86400);
            $maxPruned = $db->value('SELECT MAX(seq) FROM change_log WHERE changed_at < ?', [$pruneBefore]);
            if ($maxPruned) {
                $db->run('DELETE FROM change_log WHERE seq <= ?', [(int)$maxPruned]);
                $db->run("DELETE FROM sync_state WHERE name = 'pruned_seq'");
                $db->run("INSERT INTO sync_state (name, value) VALUES ('pruned_seq', ?)", [(string)$maxPruned]);
            }
            $db->run('DELETE FROM sync_mutations WHERE created_at < ?', [gmdate('Y-m-d H:i:s', $now - 30 * 86400)]);
            $out['tenant_backups_pruned'] = \App\Tenancy\TenantDeleter::pruneBackups((string)$cfg['storage'],
                (int)($cfg['ops']['tenant_backup_days'] ?? \App\Tenancy\TenantDeleter::BACKUP_DAYS));
            @file_put_contents(rtrim($cfg['storage'], '/') . '/ops-heartbeat.txt', gmdate('c'));
            return $out;
        } finally {
            $db->run("DELETE FROM locks WHERE name = 'tick'");
        }
    }

    /** Ereignisse, die durch Zeitablauf entstehen. Ereignisschlüssel deterministisch → keine Doppelausführung. */
    private static function timeTriggers(Db $db): int
    {
        $n = 0;
        // Nur Mandanten mit aktiver Regel; bereits ausgelöste Datensätze überspringen, damit neue nicht hinter alten verhungern
        $active = "JOIN tenants t ON t.id = x.tenant_id AND t.status IN ('active','trial')";
        $rule = fn(string $ev) => "EXISTS (SELECT 1 FROM workflow_rules wr WHERE wr.tenant_id = x.tenant_id AND wr.trigger_event = '$ev' AND wr.is_active = 1)";
        $fresh = fn(string $res, string $ev, ?string $since = null) => "NOT EXISTS (SELECT 1 FROM workflow_runs r WHERE r.tenant_id = x.tenant_id AND r.resource = '$res' AND r.record_id = x.id
            AND r.event_key LIKE '$ev:%'" . ($since ? " AND r.created_at >= '$since'" : '') . ')';
        $old3 = gmdate('Y-m-d H:i:s', time() - 3 * 86400);
        foreach ($db->all("SELECT x.id, x.tenant_id FROM leads x $active WHERE x.deleted_at IS NULL AND x.status = 'new' AND x.created_at < ? AND {$rule('lead.unworked')}
                           AND {$fresh('lead', 'lead.unworked')} ORDER BY x.id LIMIT 500", [$old3]) as $r) {
            Events::emit($db, (int)$r['tenant_id'], null, 'lead.unworked', 'lead', (int)$r['id'], [], 'lead.unworked:' . $r['id']);
            $n++;
        }
        $week = gmdate('o-W');
        $d14 = gmdate('Y-m-d H:i:s', time() - 14 * 86400);
        $d7 = gmdate('Y-m-d H:i:s', time() - 7 * 86400);
        foreach ($db->all("SELECT x.id, x.tenant_id FROM opportunities x $active JOIN pipeline_stages s ON s.tenant_id = x.tenant_id AND s.id = x.stage_id AND s.kind = 'open'
                           WHERE x.deleted_at IS NULL AND x.updated_at < ? AND NOT EXISTS (SELECT 1 FROM activities a WHERE a.tenant_id = x.tenant_id AND a.opportunity_id = x.id AND a.created_at >= ?)
                           AND {$rule('opportunity.stale')} AND {$fresh('opportunity', 'opportunity.stale', $d7)} ORDER BY x.id LIMIT 500", [$d14, $d14]) as $r) {
            Events::emit($db, (int)$r['tenant_id'], null, 'opportunity.stale', 'opportunity', (int)$r['id'], [], 'opportunity.stale:' . $r['id'] . ':' . $week);
            $n++;
        }
        foreach ($db->all("SELECT x.id, x.tenant_id FROM activities x $active WHERE x.deleted_at IS NULL AND x.done_at IS NULL AND x.due_at < ? AND x.type IN ('task','call','meeting')
                           AND {$rule('activity.overdue')} AND {$fresh('activity', 'activity.overdue')} ORDER BY x.id LIMIT 500", [utc_now()]) as $r) {
            Events::emit($db, (int)$r['tenant_id'], null, 'activity.overdue', 'activity', (int)$r['id'], [], 'activity.overdue:' . $r['id']);
            $n++;
        }
        // Kundenpflege: Kunden ohne Aktivität, Ticket oder Mail seit care_days Tagen (je Mandant), höchstens einmal im Monat
        $month = gmdate('Y-m');
        foreach ($db->all("SELECT DISTINCT wr.tenant_id FROM workflow_rules wr JOIN tenants t ON t.id = wr.tenant_id AND t.status IN ('active','trial')
                           WHERE wr.trigger_event = 'company.no_contact' AND wr.is_active = 1") as $tr) {
            $tid = (int)$tr['tenant_id'];
            $since = gmdate('Y-m-d H:i:s', time() - 86400 * max(7, (int)\App\Support\Settings::get($db, $tid, 'care_days')));
            foreach ($db->all("SELECT x.id FROM companies x WHERE x.tenant_id = ? AND x.deleted_at IS NULL AND x.customer_status = 'customer' AND x.created_at < ?
                               AND NOT EXISTS (SELECT 1 FROM activities a WHERE a.tenant_id = x.tenant_id AND a.company_id = x.id AND a.deleted_at IS NULL AND a.created_at >= ?)
                               AND NOT EXISTS (SELECT 1 FROM cases cs WHERE cs.tenant_id = x.tenant_id AND cs.company_id = x.id AND cs.updated_at >= ?)
                               AND NOT EXISTS (SELECT 1 FROM outbound_messages m JOIN contacts k ON k.tenant_id = m.tenant_id AND k.id = m.contact_id
                                               WHERE m.tenant_id = x.tenant_id AND k.company_id = x.id AND m.status = 'sent' AND m.sent_at >= ?)
                               AND {$fresh('company', 'company.no_contact', gmdate('Y-m-01 00:00:00'))} ORDER BY x.id LIMIT 500", [$tid, $since, $since, $since, $since]) as $r) {
                Events::emit($db, $tid, null, 'company.no_contact', 'company', (int)$r['id'], [], 'company.no_contact:' . $r['id'] . ':' . $month);
                $n++;
            }
        }
        return $n;
    }
}
