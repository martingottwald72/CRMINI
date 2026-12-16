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
            $out['campaign_steps'] = Campaigns::processDue($db);
            $out['sla_breaches'] = Cases::checkSla($db);
            $out['contracts'] = Contracts::daily($db);
            $out['mail'] = Messages::dispatch($db, $mailer, (string)$cfg['url']);
            $pruneBefore = gmdate('Y-m-d H:i:s', $now - 90 * 86400);
            $maxPruned = $db->value('SELECT MAX(seq) FROM change_log WHERE changed_at < ?', [$pruneBefore]);
            if ($maxPruned) {
                $db->run('DELETE FROM change_log WHERE seq <= ?', [(int)$maxPruned]);
                $db->run("DELETE FROM sync_state WHERE name = 'pruned_seq'");
                $db->run("INSERT INTO sync_state (name, value) VALUES ('pruned_seq', ?)", [(string)$maxPruned]);
            }
            $db->run('DELETE FROM sync_mutations WHERE created_at < ?', [gmdate('Y-m-d H:i:s', $now - 30 * 86400)]);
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
        $active = "JOIN tenants t ON t.id = x.tenant_id AND t.status IN ('active','trial')";
        $hasRules = fn(int $tid, string $ev) => (bool)$db->value('SELECT 1 FROM workflow_rules WHERE tenant_id = ? AND trigger_event = ? AND is_active = 1', [$tid, $ev]);
        foreach ($db->all("SELECT x.id, x.tenant_id FROM leads x $active WHERE x.deleted_at IS NULL AND x.status = 'new' AND x.created_at < ? LIMIT 500",
                     [gmdate('Y-m-d H:i:s', time() - 3 * 86400)]) as $r) {
            if ($hasRules((int)$r['tenant_id'], 'lead.unworked')) {
                Events::emit($db, (int)$r['tenant_id'], null, 'lead.unworked', 'lead', (int)$r['id'], [], 'lead.unworked:' . $r['id']);
                $n++;
            }
        }
        $week = gmdate('o-W');
        foreach ($db->all("SELECT x.id, x.tenant_id FROM opportunities x $active JOIN pipeline_stages s ON s.tenant_id = x.tenant_id AND s.id = x.stage_id AND s.kind = 'open'
                           WHERE x.deleted_at IS NULL AND x.updated_at < ? AND NOT EXISTS (SELECT 1 FROM activities a WHERE a.tenant_id = x.tenant_id AND a.opportunity_id = x.id AND a.created_at >= ?) LIMIT 500",
                     [gmdate('Y-m-d H:i:s', time() - 14 * 86400), gmdate('Y-m-d H:i:s', time() - 14 * 86400)]) as $r) {
            if ($hasRules((int)$r['tenant_id'], 'opportunity.stale')) {
                Events::emit($db, (int)$r['tenant_id'], null, 'opportunity.stale', 'opportunity', (int)$r['id'], [], 'opportunity.stale:' . $r['id'] . ':' . $week);
                $n++;
            }
        }
        foreach ($db->all("SELECT x.id, x.tenant_id FROM activities x $active WHERE x.deleted_at IS NULL AND x.done_at IS NULL AND x.due_at < ? AND x.type IN ('task','call','meeting') LIMIT 500",
                     [utc_now()]) as $r) {
            if ($hasRules((int)$r['tenant_id'], 'activity.overdue')) {
                Events::emit($db, (int)$r['tenant_id'], null, 'activity.overdue', 'activity', (int)$r['id'], [], 'activity.overdue:' . $r['id']);
                $n++;
            }
        }
        return $n;
    }
}
