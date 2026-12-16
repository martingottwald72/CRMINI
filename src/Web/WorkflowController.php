<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;
use App\Crm\Support;
use App\Workflow\Catalog;
use App\Workflow\Engine;

/** Workflow-Editor: Auslöser → Bedingungen → Aktionen (Positivliste), Testlauf, Laufprotokoll. */
final class WorkflowController
{
    public function index(Ctx $c): Response
    {
        $tid = $c->tenantId();
        return $c->render('automation/index', ['title' => 'Workflows',
            'rows' => $c->db()->all('SELECT * FROM workflow_rules WHERE tenant_id = ? ORDER BY is_active DESC, trigger_event, priority, name', [$tid]),
            'runs' => $c->db()->all('SELECT r.*, w.name FROM workflow_runs r JOIN workflow_rules w ON w.tenant_id = r.tenant_id AND w.id = r.rule_id WHERE r.tenant_id = ? ORDER BY r.id DESC LIMIT 30', [$tid]),
            'queue' => (int)$c->db()->value("SELECT COUNT(*) FROM workflow_queue WHERE tenant_id = ? AND status = 'pending'", [$tid]),
            'heartbeat' => is_file($c->app->cfg['storage'] . '/ops-heartbeat.txt') ? trim((string)file_get_contents($c->app->cfg['storage'] . '/ops-heartbeat.txt')) : null]);
    }

    public function create(Ctx $c, array $row = [], ?string $error = null): Response
    {
        $row += ['trigger_event' => $c->req->q('trigger', 'lead.created'), 'match_mode' => 'all', 'conditions' => '[]', 'actions' => '[]', 'is_active' => 1, 'priority' => 100];
        return $c->render('automation/form', $this->vars($c, 'Neuer Workflow', $row, $error), $error ? 422 : 200);
    }

    public function edit(Ctx $c, ?array $row = null, ?string $error = null, ?array $preview = null): Response
    {
        $row ??= $this->find($c);
        return $c->render('automation/form', ['preview' => $preview] + $this->vars($c, $row['name'] ?? 'Workflow', $row, $error), $error ? 422 : 200);
    }

    public function store(Ctx $c): Response
    {
        try {
            $data = $this->input($c);
        } catch (HttpException $e) {
            if ($e->status !== 422) {
                throw $e;
            }
            return $this->create($c, $this->repost($c), $e->getMessage());
        }
        $now = utc_now();
        $id = $c->db()->insert('workflow_rules', $data + ['tenant_id' => $c->tenantId(), 'published_by_user_id' => $c->userId(), 'created_at' => $now, 'updated_at' => $now]);
        Support::audit($c, 'workflow.created', 'workflow', $id);
        $c->flash('success', 'Workflow gespeichert' . ($data['is_active'] ? ' und aktiv.' : ' (pausiert).'));
        return $c->redirect($c->t("/workflows/$id"));
    }

    public function update(Ctx $c): Response
    {
        $row = $this->find($c);
        try {
            $data = $this->input($c);
        } catch (HttpException $e) {
            if ($e->status !== 422) {
                throw $e;
            }
            return $this->edit($c, ['id' => $row['id'], 'version' => $row['version']] + $this->repost($c), $e->getMessage());
        }
        $n = $c->db()->update('workflow_rules', $data + ['published_by_user_id' => $c->userId(), 'version' => (int)$row['version'] + 1, 'updated_at' => utc_now()],
            'tenant_id = ? AND id = ? AND version = ?', [$c->tenantId(), $row['id'], (int)$c->req->input('version')]);
        if ($n !== 1) {
            return $this->edit($c, null, 'Der Workflow wurde zwischenzeitlich geändert. Bitte erneut bearbeiten.');
        }
        Support::audit($c, 'workflow.updated', 'workflow', (int)$row['id']);
        $c->flash('success', 'Workflow gespeichert.');
        return $c->redirect($c->t('/workflows/' . $row['id']));
    }

    /** Testlauf ohne Seiteneffekte gegen einen Datensatz (ID). */
    public function preview(Ctx $c): Response
    {
        $row = $this->find($c);
        $res = Catalog::resourceOf($row['trigger_event']);
        $id = (int)$c->req->input('record_id');
        $record = (new Engine($c->db()))->load($c->tenantId(), $res, $id);
        if (!$record || (in_array($res, \App\Authz\Permissions::RESOURCES, true) && !$c->authz()->can($res, 'read', $record))) {
            return $this->edit($c, null, null, ['match' => false, 'reason' => 'Datensatz nicht gefunden oder nicht sichtbar.']);
        }
        return $this->edit($c, null, null, (new Engine($c->db()))->preview($c->tenantId(), $row, $id));
    }

    private function find(Ctx $c): array
    {
        return $c->db()->one('SELECT * FROM workflow_rules WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $c->id()]) ?? throw new HttpException(404, 'Workflow nicht gefunden.');
    }

    private function vars(Ctx $c, string $title, array $row, ?string $error): array
    {
        $tid = $c->tenantId();
        return ['title' => $title, 'row' => $row, 'error' => $error, 'preview' => null,
            'members' => Support::members($c),
            'templates' => array_column($c->db()->all('SELECT id, name FROM message_templates WHERE tenant_id = ? ORDER BY name', [$tid]), 'name', 'id'),
            'campaigns' => array_column($c->db()->all("SELECT id, name FROM campaigns WHERE tenant_id = ? AND deleted_at IS NULL AND status IN ('planned','active','paused') ORDER BY name", [$tid]), 'name', 'id'),
            'runs' => empty($row['id']) ? [] : $c->db()->all('SELECT * FROM workflow_runs WHERE tenant_id = ? AND rule_id = ? ORDER BY id DESC LIMIT 20', [$tid, $row['id']])];
    }

    /** Formularwerte für erneute Anzeige nach Fehler. */
    private function repost(Ctx $c): array
    {
        return ['name' => $c->req->input('name'), 'trigger_event' => $c->req->input('trigger_event'), 'match_mode' => $c->req->input('match_mode'),
            'conditions' => json_encode($c->req->post['conditions'] ?? []), 'actions' => json_encode(self::mapActions($c->req->post['actions'] ?? [])),
            'is_active' => !empty($c->req->post['is_active']), 'priority' => $c->req->input('priority', '100')];
    }

    private function input(Ctx $c): array
    {
        $name = $c->req->input('name');
        Support::required($name, 'Name');
        $trigger = $c->req->input('trigger_event');
        Catalog::resourceOf($trigger);
        [$conds, $actions] = Catalog::validate($trigger, is_array($c->req->post['conditions'] ?? null) ? $c->req->post['conditions'] : [],
            self::mapActions(is_array($c->req->post['actions'] ?? null) ? $c->req->post['actions'] : []));
        foreach ($actions as $a) {
            if (($a['type'] === 'assign' || str_starts_with($a['assignee'] ?? $a['to'] ?? '', 'user:')) ) {
                $uid = (int)($a['user_id'] ?? substr($a['assignee'] ?? $a['to'] ?? '', 5));
                Support::member($c, (string)$uid);
            }
            if ($a['type'] === 'send_email' && !$c->db()->value('SELECT 1 FROM message_templates WHERE tenant_id = ? AND id = ?', [$c->tenantId(), (int)($a['template_id'] ?? 0)])) {
                throw new HttpException(422, 'Bitte eine E-Mail-Vorlage wählen.');
            }
            if ($a['type'] === 'add_to_campaign' && !$c->db()->value('SELECT 1 FROM campaigns WHERE tenant_id = ? AND id = ?', [$c->tenantId(), (int)($a['campaign_id'] ?? 0)])) {
                throw new HttpException(422, 'Bitte eine Kampagne wählen.');
            }
        }
        return ['name' => mb_substr($name, 0, 120), 'trigger_event' => $trigger, 'match_mode' => $c->req->input('match_mode') === 'any' ? 'any' : 'all',
            'conditions' => json_encode($conds, JSON_UNESCAPED_UNICODE), 'actions' => json_encode($actions, JSON_UNESCAPED_UNICODE),
            'is_active' => (int)!empty($c->req->post['is_active']), 'priority' => max(1, min(999, (int)$c->req->input('priority', '100')))];
    }

    /** Generische Formularfelder → Aktionsparameter je Typ. */
    public static function mapActions(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            if (!is_array($r) || ($r['type'] ?? '') === '') {
                continue;
            }
            $t = (string)$r['type'];
            $text = (string)($r['text'] ?? '');
            $person = (string)($r['person'] ?? 'owner');
            $a = ['type' => $t, 'delay_days' => (int)($r['delay_days'] ?? 0)];
            $a += match ($t) {
                'create_task' => ['subject' => $text, 'due_days' => (int)($r['days'] ?? 1), 'assignee' => $person, 'priority' => (string)($r['priority'] ?? 'normal')],
                'notify' => ['to' => $person, 'text' => $text],
                'set_field' => ['field' => (string)($r['field'] ?? ''), 'value' => (string)($r['value'] ?? '')],
                'assign' => ['user_id' => str_starts_with($person, 'user:') ? substr($person, 5) : ''],
                'add_tag' => ['tag' => $text],
                'send_email' => ['template_id' => (string)($r['template_id'] ?? '')],
                'add_to_campaign' => ['campaign_id' => (string)($r['campaign_id'] ?? '')],
                'create_case' => ['subject' => $text, 'priority' => (string)($r['priority'] ?? 'normal')],
                'create_opportunity' => ['title' => $text, 'amount' => (string)($r['value'] ?? '')],
                'send_survey' => ['survey_type' => 'nps'],
                'set_lifecycle' => ['stage' => (string)($r['value'] ?? '')],
                default => [],
            };
            $out[] = $a;
        }
        return $out;
    }

    /** Aktionsparameter → generische Formularfelder (Bearbeiten). */
    public static function unmapAction(array $a): array
    {
        return ['type' => $a['type'], 'text' => $a['subject'] ?? $a['text'] ?? $a['tag'] ?? $a['title'] ?? '', 'days' => $a['due_days'] ?? '',
            'person' => $a['assignee'] ?? $a['to'] ?? (isset($a['user_id']) ? 'user:' . $a['user_id'] : 'owner'),
            'field' => $a['field'] ?? '', 'value' => $a['value'] ?? $a['amount'] ?? $a['stage'] ?? '', 'template_id' => $a['template_id'] ?? '',
            'campaign_id' => $a['campaign_id'] ?? '', 'priority' => $a['priority'] ?? 'normal', 'delay_days' => $a['delay_days'] ?? 0];
    }
}
