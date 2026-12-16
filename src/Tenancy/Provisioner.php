<?php
declare(strict_types=1);

namespace App\Tenancy;

use App\Authz\Permissions;
use App\Core\Db;

/** Legt einen Mandanten mit Standardrollen, Team und Pipeline an (in einer Transaktion). */
final class Provisioner
{
    public const DEFAULT_STAGES = [
        ['Erstgespräch', 10, 'open'], ['Bedarfsanalyse', 25, 'open'], ['Angebot', 50, 'open'],
        ['Verhandlung', 75, 'open'], ['Gewonnen', 100, 'won'], ['Verloren', 0, 'lost'],
    ];

    public function __construct(private Db $db)
    {
    }

    public function create(string $name, string $slug, bool $isDemo = false, string $plan = 'pilot', string $status = 'active'): int
    {
        if (!preg_match('/^[a-z0-9][a-z0-9-]{1,58}$/', $slug)) {
            throw new \InvalidArgumentException('Ungültiges Kürzel');
        }
        return $this->db->tx(function (Db $db) use ($name, $slug, $isDemo, $plan, $status): int {
            $now = utc_now();
            $tid = $db->insert('tenants', [
                'slug' => $slug, 'name' => $name, 'status' => $status, 'is_demo' => (int)$isDemo,
                'plan' => $plan, 'timezone' => 'Europe/Berlin', 'created_at' => $now, 'updated_at' => $now,
            ]);
            foreach (Permissions::defaultRoles() as $key => [$label, $perms]) {
                $rid = $db->insert('roles', ['tenant_id' => $tid, 'role_key' => $key, 'name' => $label, 'is_system' => 1]);
                foreach ($perms as $perm => $scope) {
                    $db->insert('role_permissions', ['tenant_id' => $tid, 'role_id' => $rid, 'permission' => $perm, 'scope' => $scope]);
                }
            }
            $db->insert('teams', ['tenant_id' => $tid, 'name' => 'Vertrieb']);
            $pid = $db->insert('pipelines', ['tenant_id' => $tid, 'name' => 'Beratungsvertrieb', 'is_default' => 1]);
            foreach (self::DEFAULT_STAGES as $i => [$stage, $prob, $kind]) {
                $db->insert('pipeline_stages', [
                    'tenant_id' => $tid, 'pipeline_id' => $pid, 'name' => $stage,
                    'position' => $i + 1, 'probability' => $prob, 'kind' => $kind,
                ]);
            }
            self::seedServiceDefaults($db, $tid);
            return $tid;
        });
    }

    /**
     * Standardkonfiguration für Marketing/Service/Automatisierung (idempotent):
     * SLA je Priorität, Bereiche, Lead-Scoring, Vorlagen und Beispiel-Workflows.
     */
    public static function seedServiceDefaults(Db $db, int $tid): void
    {
        $now = utc_now();
        $ts = ['created_at' => $now, 'updated_at' => $now];
        foreach (['urgent' => ['Dringend', 60, 480], 'high' => ['Hoch', 240, 1440], 'normal' => ['Normal', 480, 4320], 'low' => ['Niedrig', 1440, 10080]] as $prio => [$name, $first, $res]) {
            if (!$db->value('SELECT 1 FROM sla_policies WHERE tenant_id = ? AND priority = ?', [$tid, $prio])) {
                $db->insert('sla_policies', ['tenant_id' => $tid, 'name' => $name, 'priority' => $prio, 'first_response_minutes' => $first, 'resolution_minutes' => $res] + $ts);
            }
        }
        if (!$db->value('SELECT 1 FROM areas WHERE tenant_id = ?', [$tid])) {
            foreach ([['Vertrieb', 'sales', 'angebot, preis, kaufen, anfrage, beratung, interesse, kosten'],
                      ['Kundenservice', 'service', 'problem, fehler, reklamation, defekt, hilfe, support, störung, rechnung'],
                      ['Allgemein', 'both', '']] as $i => [$name, $kind, $kw]) {
                $db->insert('areas', ['tenant_id' => $tid, 'name' => $name, 'kind' => $kind, 'keywords' => $kw, 'position' => $i + 1] + $ts);
            }
        }
        if (!$db->value('SELECT 1 FROM scoring_rules WHERE tenant_id = ?', [$tid])) {
            foreach ([['lead', 'email', 'not_empty', null, 10], ['lead', 'phone', 'not_empty', null, 5], ['lead', 'priority', 'eq', 'high', 15],
                      ['lead', 'source', 'eq', 'Empfehlung', 20], ['contact', 'position', 'contains', 'Geschäftsführ', 15]] as [$ent, $f, $op, $v, $pts]) {
                $db->insert('scoring_rules', ['tenant_id' => $tid, 'entity' => $ent, 'field' => $f, 'op' => $op, 'value' => $v, 'points' => $pts] + $ts);
            }
        }
        if (!$db->value('SELECT 1 FROM message_templates WHERE tenant_id = ?', [$tid])) {
            $db->insert('message_templates', ['tenant_id' => $tid, 'name' => 'Einladung Info-Webinar', 'channel' => 'email',
                'subject' => 'Einladung: unser kostenloses Info-Webinar',
                'body' => "Guten Tag {{first_name}} {{last_name}},\n\nwir laden Sie herzlich zu unserem Info-Webinar ein.\nAlle Details: https://example.com/webinar\n\nViele Grüße\n{{tenant}}"] + $ts);
            $db->insert('message_templates', ['tenant_id' => $tid, 'name' => 'Nachfassen', 'channel' => 'email',
                'subject' => 'Kurze Rückfrage',
                'body' => "Guten Tag {{first_name}} {{last_name}},\n\nhaben Sie Fragen zu unserem Angebot? Antworten Sie einfach auf diese Nachricht.\n\nViele Grüße\n{{tenant}}"] + $ts);
        }
        if (!$db->value('SELECT 1 FROM workflow_rules WHERE tenant_id = ?', [$tid])) {
            $rule = static fn(string $name, string $trigger, array $conds, array $actions) => $db->insert('workflow_rules', [
                'tenant_id' => $tid, 'name' => $name, 'trigger_event' => $trigger, 'match_mode' => 'all',
                'conditions' => json_encode($conds, JSON_UNESCAPED_UNICODE), 'actions' => json_encode($actions, JSON_UNESCAPED_UNICODE),
                'is_active' => 1, 'priority' => 100] + $ts);
            $rule('Neuer Lead → qualifizieren', 'lead.created', [], [['type' => 'create_task', 'subject' => 'Lead qualifizieren: {{title}}', 'due_days' => 2, 'assignee' => 'owner']]);
            $rule('Chance gewonnen → Übergabe', 'opportunity.won', [], [['type' => 'create_task', 'subject' => 'Projektübergabe vorbereiten: {{title}}', 'due_days' => 1, 'assignee' => 'owner']]);
            $rule('Dringendes Ticket → Hinweis', 'case.created', [['field' => 'priority', 'op' => 'eq', 'value' => 'urgent']], [['type' => 'notify', 'to' => 'assignee', 'text' => 'Dringendes Ticket {{number}}: {{subject}}']]);
            $rule('SLA verletzt → Teamleitung informieren', 'case.sla_breached', [], [['type' => 'notify', 'to' => 'owner', 'text' => 'SLA überschritten: {{number}} {{subject}}']]);
            $rule('Vertragsverlängerung fällig → Termin', 'contract.renewal_due', [], [['type' => 'create_task', 'subject' => 'Verlängerungsgespräch: {{title}}', 'due_days' => 7, 'assignee' => 'owner']]);
            $rule('Unzufriedener Kunde → Rückruf', 'survey.answered', [['field' => 'type', 'op' => 'eq', 'value' => 'nps'], ['field' => 'score', 'op' => 'lt', 'value' => '7']], [['type' => 'create_task', 'subject' => 'Rückruf: kritische Bewertung ({{score}})', 'due_days' => 1, 'assignee' => 'owner', 'priority' => 'high']]);
        }
    }

    public function roleId(int $tenantId, string $key): int
    {
        $id = $this->db->value('SELECT id FROM roles WHERE tenant_id = ? AND role_key = ?', [$tenantId, $key]);
        if (!$id) {
            throw new \RuntimeException('Rolle fehlt');
        }
        return (int)$id;
    }
}
