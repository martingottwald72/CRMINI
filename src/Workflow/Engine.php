<?php
declare(strict_types=1);

namespace App\Workflow;

use App\Core\Db;
use App\Marketing\Campaigns;
use App\Marketing\Messages;
use App\Service\Cases;
use App\Service\Surveys;
use App\Sync\Registry;
use App\Support\Notifications;
use App\Support\Tags;

/**
 * Führt Workflow-Regeln aus. Regeln wirken nur im eigenen Mandanten, Aktionen nur aus der Positivliste.
 * Idempotenz: workflow_runs (rule, event_key) und workflow_queue (rule, event_key, action_index) sind UNIQUE.
 */
final class Engine
{
    public const TABLES = Registry::TABLES + ['survey' => 'survey_responses'];

    public function __construct(private Db $db)
    {
    }

    public function handle(int $tid, ?int $actor, string $event, string $resource, int $id, array $changes, string $eventKey): void
    {
        if (!$this->tenantActive($tid)) {
            return; // gesperrter Mandant → Läufe pausiert
        }
        $rules = $this->db->all('SELECT * FROM workflow_rules WHERE tenant_id = ? AND trigger_event = ? AND is_active = 1 ORDER BY priority, id', [$tid, $event]);
        foreach ($rules as $rule) {
            $this->runRule($tid, $rule, $resource, $id, $changes, $eventKey);
        }
    }

    /** Vorschau ohne Seiteneffekte: Würde die Regel für diesen Datensatz greifen? */
    public function preview(int $tid, array $rule, int $id): array
    {
        $resource = Catalog::resourceOf($rule['trigger_event']);
        $record = $this->load($tid, $resource, $id);
        if (!$record) {
            return ['match' => false, 'reason' => 'Datensatz nicht gefunden'];
        }
        $match = $this->matches($record, json_decode($rule['conditions'], true) ?: [], $rule['match_mode'], []);
        return ['match' => $match, 'actions' => json_decode($rule['actions'], true) ?: []];
    }

    private function runRule(int $tid, array $rule, string $resource, int $id, array $changes, string $eventKey): void
    {
        $record = $this->load($tid, $resource, $id);
        if (!$record) {
            return;
        }
        if (!$this->matches($record, json_decode($rule['conditions'], true) ?: [], $rule['match_mode'], $changes)) {
            return;
        }
        try {
            $runId = $this->db->insert('workflow_runs', ['tenant_id' => $tid, 'rule_id' => (int)$rule['id'], 'event_key' => mb_substr($eventKey, 0, 80),
                'resource' => $resource, 'record_id' => $id, 'status' => 'running', 'created_at' => utc_now()]);
        } catch (\PDOException $e) {
            if ($this->db->isUniqueViolation($e)) {
                return; // bereits für dieses Ereignis gelaufen
            }
            throw $e;
        }
        $log = [];
        $status = 'ok';
        foreach (json_decode($rule['actions'], true) ?: [] as $i => $action) {
            if (!empty($action['delay_days'])) {
                try {
                    $this->db->insert('workflow_queue', ['tenant_id' => $tid, 'rule_id' => (int)$rule['id'], 'action_index' => $i, 'event_key' => mb_substr($eventKey, 0, 80),
                        'resource' => $resource, 'record_id' => $id, 'run_at' => gmdate('Y-m-d H:i:s', time() + 86400 * (int)$action['delay_days']),
                        'status' => 'pending', 'created_at' => utc_now()]);
                    $log[] = "#$i geplant in {$action['delay_days']} Tagen";
                } catch (\PDOException $e) {
                    if (!$this->db->isUniqueViolation($e)) {
                        throw $e;
                    }
                }
                continue;
            }
            try {
                $log[] = "#$i " . $this->execute($tid, $rule, $resource, $record, $action);
            } catch (\Throwable $e) {
                $status = 'error';
                $log[] = "#$i Fehler: " . mb_substr($e->getMessage(), 0, 150);
            }
        }
        $this->db->run('UPDATE workflow_runs SET status = ?, log = ? WHERE tenant_id = ? AND id = ?', [$status, implode("\n", $log), $tid, $runId]);
        $this->db->run('UPDATE workflow_rules SET run_count = run_count + 1, last_run_at = ? WHERE tenant_id = ? AND id = ?', [utc_now(), $tid, $rule['id']]);
    }

    /** Fällige verzögerte Aktionen (Konsole: tick). */
    public function processQueue(int $limit = 200): int
    {
        $n = 0;
        foreach ($this->db->all("SELECT * FROM workflow_queue WHERE status = 'pending' AND run_at <= ? ORDER BY run_at LIMIT $limit", [utc_now()]) as $q) {
            $tid = (int)$q['tenant_id'];
            $claimed = $this->db->run("UPDATE workflow_queue SET status = 'running' WHERE id = ? AND status = 'pending'", [$q['id']])->rowCount();
            if (!$claimed) {
                continue;
            }
            $rule = $this->db->one('SELECT * FROM workflow_rules WHERE tenant_id = ? AND id = ?', [$tid, $q['rule_id']]);
            $record = $this->load($tid, $q['resource'], (int)$q['record_id']);
            $status = 'done';
            if (!$rule || !$rule['is_active'] || !$record || !$this->tenantActive($tid)) {
                $status = 'skipped';
            } else {
                $action = (json_decode($rule['actions'], true) ?: [])[(int)$q['action_index']] ?? null;
                try {
                    $action ? $this->execute($tid, $rule, $q['resource'], $record, $action) : $status = 'skipped';
                } catch (\Throwable) {
                    $status = 'error';
                }
            }
            $this->db->run('UPDATE workflow_queue SET status = ? WHERE id = ?', [$status, $q['id']]);
            $n++;
        }
        return $n;
    }

    public function load(int $tid, string $resource, int $id): ?array
    {
        $table = self::TABLES[$resource] ?? null;
        if (!$table) {
            return null;
        }
        $row = $this->db->one("SELECT * FROM $table WHERE tenant_id = ? AND id = ?", [$tid, $id]);
        return $row && empty($row['deleted_at']) ? $row : null;
    }

    public function matches(array $record, array $conditions, string $mode, array $changes): bool
    {
        if (!$conditions) {
            return true;
        }
        $results = [];
        foreach ($conditions as $c) {
            $actual = match ($c['field']) {
                '_from' => $changes['from'] ?? null,
                '_to' => $changes['to'] ?? null,
                default => $record[$c['field']] ?? null,
            };
            $results[] = self::test($actual, $c['op'], (string)($c['value'] ?? ''));
        }
        return $mode === 'any' ? in_array(true, $results, true) : !in_array(false, $results, true);
    }

    public static function test(mixed $actual, string $op, string $value): bool
    {
        $a = $actual === null ? '' : (string)$actual;
        return match ($op) {
            'eq' => mb_strtolower($a) === mb_strtolower($value),
            'neq' => mb_strtolower($a) !== mb_strtolower($value),
            'contains' => $value !== '' && mb_stripos($a, $value) !== false,
            'empty' => $a === '',
            'not_empty' => $a !== '',
            'gt' => is_numeric($a) && is_numeric($value) ? (float)$a > (float)$value : ($a !== '' && strcmp($a, $value) > 0),
            'lt' => is_numeric($a) && is_numeric($value) ? (float)$a < (float)$value : ($a !== '' && strcmp($a, $value) < 0),
            'in' => in_array(mb_strtolower($a), array_map(fn($v) => mb_strtolower(trim($v)), explode(',', $value)), true),
            default => false,
        };
    }

    /** Platzhalter {{feld}} aus dem Datensatz (nur skalare Werte, gekürzt). */
    public static function render(string $text, array $record): string
    {
        // {{name}}: Personenname, sonst Titel/Betreff/Name des Datensatzes
        $person = trim(($record['first_name'] ?? '') . ' ' . ($record['last_name'] ?? ''));
        $record['name'] = $person !== '' ? $person : ($record['contact_name'] ?? $record['name'] ?? $record['title'] ?? $record['subject'] ?? '');
        return preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', static function ($m) use ($record) {
            $v = $record[$m[1]] ?? '';
            return is_scalar($v) ? mb_substr((string)$v, 0, 120) : '';
        }, $text) ?? $text;
    }

    private function execute(int $tid, array $rule, string $resource, array $record, array $a): string
    {
        $now = utc_now();
        $refs = $this->refs($tid, $resource, $record);
        switch ($a['type']) {
            case 'create_task':
                $assignee = $this->person($tid, $a['assignee'] ?? 'owner', $record, $refs, $rule);
                $id = $this->db->insert('activities', [
                    'tenant_id' => $tid, 'type' => 'task', 'subject' => mb_substr(self::render($a['subject'] ?? 'Aufgabe', $record), 0, 190),
                    'body' => 'Automatisch angelegt durch Workflow „' . $rule['name'] . '“.',
                    'due_at' => gmdate('Y-m-d 08:00:00', time() + 86400 * max(0, (int)($a['due_days'] ?? 1))),
                    'priority' => in_array($a['priority'] ?? '', ['low', 'normal', 'high'], true) ? $a['priority'] : 'normal',
                    'assignee_user_id' => $assignee, 'owner_user_id' => $assignee, 'team_id' => $record['team_id'] ?? null,
                    'created_at' => $now, 'updated_at' => $now,
                ] + $refs);
                return "Aufgabe #$id angelegt";
            case 'notify':
                $to = $this->person($tid, $a['to'] ?? 'owner', $record, $refs, $rule);
                if (!$to) {
                    return 'keine Empfängerperson';
                }
                Notifications::add($this->db, $tid, $to, self::render($a['text'] ?? $rule['name'], $record), $this->link($resource, $record));
                return 'Hinweis an Nutzer ' . $to;
            case 'set_field':
                $allowed = Catalog::SETTABLE[$resource] ?? [];
                if (!array_key_exists($a['field'] ?? '', $allowed)) {
                    return 'Feld nicht erlaubt';
                }
                if ($a['field'] === 'status') {
                    $allowedTo = match ($resource) {
                        'lead' => \App\Crm\LeadController::TRANSITIONS[$record['status']] ?? [],
                        'case' => Cases::TRANSITIONS[$record['status']] ?? [],
                        default => [],
                    };
                    if ($resource === 'campaign_member') {
                        Campaigns::changeStatus($this->db, $tid, (int)$record['id'], (string)$a['value']);
                        return 'Status gesetzt';
                    }
                    if (!in_array($a['value'], $allowedTo, true)) {
                        return 'Statuswechsel ' . $record['status'] . ' → ' . $a['value'] . ' nicht zulässig – übersprungen';
                    }
                    if ($resource === 'case') {
                        Cases::setStatus($this->db, $tid, $record, (string)$a['value'], null);
                        return 'Status gesetzt';
                    }
                }
                $table = self::TABLES[$resource];
                $this->db->run("UPDATE $table SET {$a['field']} = ?, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ?",
                    [mb_substr((string)$a['value'], 0, 190), $now, $tid, $record['id']]);
                return "{$a['field']} gesetzt";
            case 'assign':
                $uid = (int)($a['user_id'] ?? 0);
                if (!$this->db->value("SELECT 1 FROM memberships WHERE tenant_id = ? AND user_id = ? AND status = 'active'", [$tid, $uid])
                    || !array_key_exists('owner_user_id', $record)) {
                    return 'Person gehört nicht zum Mandanten';
                }
                $table = self::TABLES[$resource];
                $col = $resource === 'case' ? 'assignee_user_id' : 'owner_user_id';
                $this->db->run("UPDATE $table SET $col = ?, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ?", [$uid, $now, $tid, $record['id']]);
                return "zugewiesen an $uid";
            case 'add_tag':
                Tags::add($this->db, $tid, $resource, (int)$record['id'], (string)($a['tag'] ?? ''));
                return 'Schlagwort gesetzt';
            case 'send_email':
                $tpl = $this->db->one('SELECT * FROM message_templates WHERE tenant_id = ? AND id = ?', [$tid, (int)($a['template_id'] ?? 0)]);
                $person = $this->recipient($tid, $resource, $record, $refs);
                if (!$tpl || !$person) {
                    return 'keine Vorlage oder kein Empfänger';
                }
                $st = Messages::queueTemplate($this->db, $tid, $tpl, $person, ['marketing' => true]);
                return "E-Mail $st";
            case 'add_to_campaign':
                $cid = (int)($a['campaign_id'] ?? 0);
                $n = Campaigns::enroll($this->db, $tid, $cid, $refs['contact_id'] ? [$refs['contact_id']] : [], $refs['lead_id'] ? [$refs['lead_id']] : [], 'workflow');
                return "$n Teilnehmer hinzugefügt";
            case 'create_case':
                $id = Cases::create($this->db, $tid, null, [
                    'subject' => self::render($a['subject'] ?? 'Ticket', $record), 'priority' => $a['priority'] ?? 'normal', 'channel' => 'other',
                    'company_id' => $refs['company_id'], 'contact_id' => $refs['contact_id'],
                ]);
                return "Ticket #$id angelegt";
            case 'create_opportunity':
                $stage = $this->db->one("SELECT s.id, s.pipeline_id, s.probability FROM pipeline_stages s JOIN pipelines p ON p.tenant_id = s.tenant_id AND p.id = s.pipeline_id
                    WHERE s.tenant_id = ? AND p.is_default = 1 AND s.kind = 'open' ORDER BY s.position LIMIT 1", [$tid]);
                if (!$stage) {
                    return 'keine Pipeline';
                }
                $owner = $this->person($tid, 'owner', $record, $refs, $rule);
                $id = $this->db->insert('opportunities', [
                    'tenant_id' => $tid, 'title' => mb_substr(self::render($a['title'] ?? 'Neue Chance', $record), 0, 190),
                    'company_id' => $refs['company_id'], 'contact_id' => $refs['contact_id'], 'pipeline_id' => $stage['pipeline_id'],
                    'stage_id' => $stage['id'], 'probability' => $stage['probability'], 'amount_cents' => (int)parse_money($a['amount'] ?? '0'),
                    'currency' => 'EUR', 'campaign_id' => $refs['campaign_id'], 'owner_user_id' => $owner, 'team_id' => $record['team_id'] ?? null,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                return "Chance #$id angelegt";
            case 'send_survey':
                if (!$refs['contact_id']) {
                    return 'kein Kontakt';
                }
                Surveys::send($this->db, $tid, 'nps', (int)$refs['contact_id'], ['case_id' => $refs['case_id'], 'project_id' => $refs['project_id']]);
                return 'Umfrage gesendet';
            case 'set_lifecycle':
                $allowed = Catalog::SETTABLE['contact']['lifecycle_stage'];
                if (!$refs['contact_id'] || !in_array($a['stage'] ?? '', $allowed, true)) {
                    return 'kein Kontakt oder ungültige Stufe';
                }
                $from = (string)$this->db->value('SELECT lifecycle_stage FROM contacts WHERE tenant_id = ? AND id = ?', [$tid, $refs['contact_id']]);
                $this->db->run('UPDATE contacts SET lifecycle_stage = ?, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ?', [$a['stage'], $now, $tid, $refs['contact_id']]);
                if ($from !== $a['stage']) {
                    Events::emit($this->db, $tid, null, 'contact.lifecycle_changed', 'contact', (int)$refs['contact_id'], ['field' => 'lifecycle_stage', 'from' => $from, 'to' => $a['stage']]);
                }
                return 'Lebenszyklus gesetzt';
        }
        return 'unbekannt';
    }

    /** Bezüge eines Datensatzes für abgeleitete Aktionen (nur Spalten im selben Mandanten). */
    private function refs(int $tid, string $resource, array $r): array
    {
        $out = ['company_id' => $r['company_id'] ?? null, 'contact_id' => $r['contact_id'] ?? null, 'lead_id' => $r['lead_id'] ?? null,
            'opportunity_id' => $r['opportunity_id'] ?? null, 'project_id' => $r['project_id'] ?? null, 'case_id' => $r['case_id'] ?? null,
            'campaign_id' => $r['campaign_id'] ?? null];
        match ($resource) {
            'company' => $out['company_id'] = $r['id'],
            'contact' => $out['contact_id'] = $r['id'],
            'lead' => $out['lead_id'] = $r['id'],
            'opportunity' => $out['opportunity_id'] = $r['id'],
            'project' => $out['project_id'] = $r['id'],
            'case' => $out['case_id'] = $r['id'],
            'campaign_member' => $out['campaign_id'] = $r['campaign_id'],
            default => null,
        };
        if ($resource === 'contract' && !empty($r['renewal_opportunity_id'])) {
            $out['opportunity_id'] = $r['renewal_opportunity_id'];   // Aufgaben zur Verlängerung hängen an der Verlängerungschance
        }
        if ($resource === 'contract' && !$out['contact_id'] && $out['company_id']) {
            $out['contact_id'] = $this->db->value('SELECT id FROM contacts WHERE tenant_id = ? AND company_id = ? AND deleted_at IS NULL ORDER BY id LIMIT 1', [$tid, $out['company_id']]);
        }
        return array_map(fn($v) => $v === null ? null : (int)$v, $out);
    }

    /** Zielperson: owner | assignee | user:<id> – immer aktives Mitglied des Mandanten. */
    private function person(int $tid, string $spec, array $record, array $refs, array $rule): ?int
    {
        $candidates = [];
        if (str_starts_with($spec, 'user:')) {
            $candidates[] = (int)substr($spec, 5);
        } elseif ($spec === 'assignee') {
            $candidates[] = $record['assignee_user_id'] ?? null;
            $candidates[] = $record['owner_user_id'] ?? null;
        } else {
            $candidates[] = $record['owner_user_id'] ?? null;
        }
        foreach (['company_id' => 'companies', 'contact_id' => 'contacts', 'opportunity_id' => 'opportunities'] as $col => $table) {
            if ($refs[$col]) {
                $candidates[] = $this->db->value("SELECT owner_user_id FROM $table WHERE tenant_id = ? AND id = ?", [$tid, $refs[$col]]);
            }
        }
        $candidates[] = $rule['published_by_user_id'] ?? null;
        foreach ($candidates as $uid) {
            if ($uid && $this->db->value("SELECT 1 FROM memberships WHERE tenant_id = ? AND user_id = ? AND status = 'active'", [$tid, (int)$uid])) {
                return (int)$uid;
            }
        }
        // letzte Rückfallebene: erste aktive Administration
        $admin = $this->db->value("SELECT m.user_id FROM memberships m JOIN membership_roles mr ON mr.tenant_id = m.tenant_id AND mr.membership_id = m.id
            JOIN roles r ON r.tenant_id = mr.tenant_id AND r.id = mr.role_id WHERE m.tenant_id = ? AND m.status = 'active' AND r.role_key = 'admin' ORDER BY m.id LIMIT 1", [$tid]);
        return $admin ? (int)$admin : null;
    }

    private function recipient(int $tid, string $resource, array $record, array $refs): ?array
    {
        if ($refs['contact_id']) {
            return $this->db->one('SELECT id AS contact_id, NULL AS lead_id, first_name, last_name, email, email_consent, do_not_contact FROM contacts WHERE tenant_id = ? AND id = ? AND deleted_at IS NULL', [$tid, $refs['contact_id']]);
        }
        if ($refs['lead_id']) {
            return $this->db->one("SELECT NULL AS contact_id, id AS lead_id, contact_name AS first_name, '' AS last_name, email, email_consent, 0 AS do_not_contact FROM leads WHERE tenant_id = ? AND id = ? AND deleted_at IS NULL", [$tid, $refs['lead_id']]);
        }
        return null;
    }

    private function link(string $resource, array $record): ?string
    {
        $path = ['lead' => 'leads', 'contact' => 'contacts', 'company' => 'companies', 'opportunity' => 'opportunities', 'quote' => 'quotes',
            'order' => 'orders', 'project' => 'projects', 'contract' => 'contracts', 'case' => 'cases', 'activity' => 'tasks'][$resource] ?? null;
        return $path ? "/$path/" . ($resource === 'activity' ? '' : $record['id']) : null;
    }

    private function tenantActive(int $tid): bool
    {
        return in_array($this->db->value('SELECT status FROM tenants WHERE id = ?', [$tid]), ['active', 'trial'], true);
    }
}
