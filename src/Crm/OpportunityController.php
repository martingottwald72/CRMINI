<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;

final class OpportunityController
{
    public function index(Ctx $c): Response
    {
        [$w, $p] = $c->authz()->scopeSql('opportunity', 'read', 'x');
        $state = $c->req->q('state', 'open');
        if (in_array($state, ['open', 'won', 'lost'], true)) {
            $w .= ' AND s.kind = ?';
            $p[] = $state;
        }
        $rows = $c->db()->all(
            "SELECT x.*, s.name AS stage_name, s.kind, co.name AS company_name, u.name AS owner_name
             FROM opportunities x
             JOIN pipeline_stages s ON s.tenant_id = x.tenant_id AND s.id = x.stage_id
             LEFT JOIN companies co ON co.tenant_id = x.tenant_id AND co.id = x.company_id AND co.deleted_at IS NULL
             LEFT JOIN users u ON u.id = x.owner_user_id
             WHERE $w ORDER BY s.position, x.expected_close_date LIMIT 500", $p
        );
        // Dokumentierte Berechnung: Summe = Σ Wert; gewichtet = Σ Wert × Wahrscheinlichkeit / 100 (nur sichtbare, gefilterte Chancen).
        $sum = array_sum(array_map(fn($r) => (int)$r['amount_cents'], $rows));
        $weighted = (int)round(array_sum(array_map(fn($r) => (int)$r['amount_cents'] * (int)$r['probability'] / 100, $rows)));
        return $c->render('crm/opportunities/index', ['title' => 'Verkaufschancen', 'rows' => $rows, 'state' => $state, 'sum' => $sum, 'weighted' => $weighted]);
    }

    public function board(Ctx $c): Response
    {
        $tid = $c->tenantId();
        $pipelines = $c->db()->all('SELECT * FROM pipelines WHERE tenant_id = ? ORDER BY is_default DESC, name', [$tid]);
        $want = (int)$c->req->q('pipeline');
        $pipeline = current(array_filter($pipelines, fn($x) => (int)$x['id'] === $want)) ?: $pipelines[0];
        $stages = $c->db()->all('SELECT * FROM pipeline_stages WHERE tenant_id = ? AND pipeline_id = ? ORDER BY position', [$tid, $pipeline['id']]);
        [$w, $p] = $c->authz()->scopeSql('opportunity', 'read', 'x');
        $rows = $c->db()->all(
            "SELECT x.*, co.name AS company_name FROM opportunities x
             LEFT JOIN companies co ON co.tenant_id = x.tenant_id AND co.id = x.company_id AND co.deleted_at IS NULL
             WHERE $w AND x.pipeline_id = ? ORDER BY x.expected_close_date", [...$p, $pipeline['id']]
        );
        [$wu, $pu] = $c->authz()->scopeSql('opportunity', 'update', 'x');
        $editable = array_flip(array_map('intval', array_column($c->db()->all("SELECT x.id FROM opportunities x WHERE $wu", $pu), 'id')));
        $byStage = [];
        foreach ($rows as $r) {
            $byStage[$r['stage_id']][] = $r;
        }
        return $c->render('crm/opportunities/board', ['title' => 'Pipeline', 'stages' => $stages, 'byStage' => $byStage, 'editable' => $editable,
            'pipelines' => $pipelines, 'pipeline' => $pipeline]);
    }

    public function create(Ctx $c, array $row = [], ?string $error = null): Response
    {
        $row += ['currency' => 'EUR', 'company_id' => $c->req->q('company_id')];
        return $c->render('crm/opportunities/form', $this->formVars($c, 'Verkaufschance anlegen', $row, $error, $c->authz()->scope('opportunity', 'assign') > 0, true), $error ? 422 : 200);
    }

    public function store(Ctx $c): Response
    {
        return Support::form($c, function () use ($c) {
            $data = $this->input($c) + Support::ownership($c, 'opportunity');
            $stage = $this->stageRow($c, (int)$c->req->input('stage_id'));
            if ($stage['kind'] !== 'open') {
                throw new HttpException(422, 'Neue Chancen beginnen in einer offenen Phase.');
            }
            $now = utc_now();
            $data['probability'] ??= (int)$stage['probability'];
            $id = $c->db()->insert('opportunities', $data + [
                'tenant_id' => $c->tenantId(), 'pipeline_id' => $stage['pipeline_id'], 'stage_id' => $stage['id'],
                'created_at' => $now, 'updated_at' => $now,
            ]);
            Support::audit($c, 'opportunity.created', 'opportunity', $id);
            \App\Workflow\Events::emit($c->db(), $c->tenantId(), $c->userId(), 'opportunity.created', 'opportunity', $id);
            $c->flash('success', 'Verkaufschance angelegt.');
            return $c->redirect($c->t("/opportunities/$id"));
        }, fn($err) => $this->create($c, $c->req->post, $err));
    }

    public function show(Ctx $c): Response
    {
        $row = $c->authz()->find('opportunity', $c->id());
        $db = $c->db();
        $stage = $this->stageRow($c, (int)$row['stage_id']);
        $company = $contact = null;
        if ($row['company_id']) {
            [$w, $p] = $c->authz()->scopeSql('company', 'read', 'x');
            $company = $db->one("SELECT x.id, x.name FROM companies x WHERE $w AND x.id = ?", [...$p, $row['company_id']]);
        }
        if ($row['contact_id']) {
            [$w, $p] = $c->authz()->scopeSql('contact', 'read', 'x');
            $contact = $db->one("SELECT x.id, x.first_name, x.last_name FROM contacts x WHERE $w AND x.id = ?", [...$p, $row['contact_id']]);
        }
        $quotes = [];
        if ($c->authz()->scope('quote', 'read') > 0) {
            [$wq, $pq] = $c->authz()->scopeSql('quote', 'read', 'q');
            $quotes = $db->all("SELECT q.id, q.number, q.title, q.status, q.current_version, v.amount_cents, v.currency FROM quotes q
                                JOIN quote_versions v ON v.tenant_id = q.tenant_id AND v.quote_id = q.id AND v.version_no = q.current_version
                                WHERE $wq AND q.opportunity_id = ? ORDER BY q.created_at DESC", [...$pq, $row['id']]);
        }
        [$wor, $por] = $c->authz()->scopeSql('order', 'read', 'o');
        $order = $db->one("SELECT o.id, o.number, p.id AS project_id FROM orders o LEFT JOIN projects p ON p.tenant_id = o.tenant_id AND p.order_id = o.id
                           WHERE $wor AND o.opportunity_id = ?", [...$por, $row['id']]);
        $hasOrder = $order || $db->value('SELECT 1 FROM orders WHERE tenant_id = ? AND opportunity_id = ?', [$c->tenantId(), $row['id']]);
        return $c->render('crm/opportunities/show', [
            'quotes' => $quotes, 'order' => $order, 'hasOrder' => (bool)$hasOrder,
            'title' => $row['title'], 'row' => $row, 'stage' => $stage, 'company' => $company, 'contact' => $contact,
            'stages' => $db->all('SELECT * FROM pipeline_stages WHERE tenant_id = ? AND pipeline_id = ? ORDER BY position', [$c->tenantId(), $row['pipeline_id']]),
            'owner' => $row['owner_user_id'] ? $db->value('SELECT name FROM users WHERE id = ?', [$row['owner_user_id']]) : null,
            'timeline' => Support::timeline($c, 'opportunity_id', (int)$row['id']),
            'refs' => ['opportunity_id' => $row['id'], 'company_id' => $row['company_id']], 'members' => Support::members($c),
            'canEdit' => $c->authz()->can('opportunity', 'update', $row),
        ]);
    }

    public function edit(Ctx $c, ?array $override = null, ?string $error = null): Response
    {
        $row = $c->authz()->find('opportunity', $c->id(), 'update');
        $row['amount'] = number_format((int)$row['amount_cents'] / 100, 2, ',', '.');
        return $c->render('crm/opportunities/form', $this->formVars($c, 'Verkaufschance bearbeiten', ($override ?? []) + $row, $error, $c->authz()->can('opportunity', 'assign', $row), false), $error ? 422 : 200);
    }

    public function update(Ctx $c): Response
    {
        $row = $c->authz()->find('opportunity', $c->id(), 'update');
        return Support::form($c, function () use ($c, $row) {
            $data = $this->input($c) + Support::ownership($c, 'opportunity', $row);
            if ($data['probability'] === null) {
                unset($data['probability']);
            }
            if (!Support::updateVersioned($c, 'opportunities', $row, $data)) {
                return $this->edit($c, null, 'Die Chance wurde zwischenzeitlich geändert. Bitte prüfen und erneut speichern.');
            }
            Support::audit($c, 'opportunity.updated', 'opportunity', (int)$row['id']);
            $c->flash('success', 'Änderungen gespeichert.');
            return $c->redirect($c->t('/opportunities/' . $row['id']));
        }, fn($err) => $this->edit($c, $c->req->post, $err));
    }

    /** Phasenwechsel (auch Tastatur-Alternative zum Kanban). */
    public function stage(Ctx $c): Response
    {
        $row = $c->authz()->find('opportunity', $c->id(), 'update');
        $stage = $this->stageRow($c, (int)$c->req->input('stage_id'));
        if ((int)$stage['pipeline_id'] !== (int)$row['pipeline_id']) {
            throw new HttpException(422, 'Die Phase gehört zu einer anderen Pipeline.');
        }
        $back = $c->req->input('back') === 'board' ? $c->t('/pipeline') . '?pipeline=' . (int)$row['pipeline_id'] : $c->t('/opportunities/' . $row['id']);
        $reason = Support::str($c, 'lost_reason');
        if ($stage['kind'] === 'lost' && $reason === null) {
            $c->flash('error', 'Bitte einen Verlustgrund angeben.');
            return $c->redirect($c->t('/opportunities/' . $row['id']) . '#phase');
        }
        $now = utc_now();
        $c->db()->update('opportunities', [
            'stage_id' => $stage['id'], 'probability' => (int)$stage['probability'],
            'won_at' => $stage['kind'] === 'won' ? ($row['won_at'] ?? $now) : null,
            'closed_at' => $stage['kind'] === 'open' ? null : ($row['closed_at'] ?? $now),
            'lost_reason' => $stage['kind'] === 'lost' ? $reason : null,
            'version' => (int)$row['version'] + 1, 'updated_at' => $now,
        ], 'tenant_id = ? AND id = ? AND version = ?', [$c->tenantId(), $row['id'], $this->expectedVersion($c, $row)]) === 1
            ?: throw new HttpException(409, 'Die Verkaufschance wurde zwischenzeitlich geändert. Bitte neu laden und erneut wählen.');
        $old = $this->stageRow($c, (int)$row['stage_id']);
        Support::history($c, ['opportunity_id' => $row['id'], 'company_id' => $row['company_id']], 'Phase: ' . $old['name'] . ' → ' . $stage['name']);
        Support::audit($c, 'opportunity.stage', 'opportunity', (int)$row['id'], ['stage' => (int)$stage['id']]);
        if ((int)$old['id'] !== (int)$stage['id']) {
            \App\Workflow\Events::emit($c->db(), $c->tenantId(), $c->userId(), 'opportunity.stage_changed', 'opportunity', (int)$row['id'], ['field' => 'stage_id', 'from' => (string)$old['id'], 'to' => (string)$stage['id']]);
            if ($stage['kind'] !== 'open' && $old['kind'] === 'open') {
                \App\Workflow\Events::emit($c->db(), $c->tenantId(), $c->userId(), 'opportunity.' . $stage['kind'], 'opportunity', (int)$row['id']);
            }
        }
        $c->flash('success', 'Phase geändert: ' . $stage['name'] . '.');
        return $c->redirect($back);
    }

    /** Gesendete Version (Formular) oder – ohne Angabe – die eben gelesene (Projektregel 7). */
    private function expectedVersion(Ctx $c, array $row): int
    {
        $v = $c->req->input('version');
        return $v !== '' ? (int)$v : (int)$row['version'];
    }

    private function stageRow(Ctx $c, int $id): array
    {
        $s = $c->db()->one('SELECT * FROM pipeline_stages WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $id]);
        if (!$s) {
            throw new HttpException(422, 'Unbekannte Phase.');
        }
        return $s;
    }

    private function formVars(Ctx $c, string $title, array $row, ?string $error, bool $canAssign, bool $isNew): array
    {
        $db = $c->db();
        [$wc, $pc] = $c->authz()->scopeSql('company', 'read', 'x');
        [$wk, $pk] = $c->authz()->scopeSql('contact', 'read', 'x');
        return ['title' => $title, 'row' => $row, 'error' => $error, 'canAssign' => $canAssign, 'isNew' => $isNew,
            'members' => Support::members($c), 'teams' => Support::teams($c),
            'companies' => $db->all("SELECT x.id, x.name FROM companies x WHERE $wc ORDER BY x.name LIMIT 1000", $pc),
            'contacts' => $db->all("SELECT x.id, x.first_name, x.last_name FROM contacts x WHERE $wk ORDER BY x.last_name LIMIT 1000", $pk),
            'stages' => $db->all("SELECT s.*, p.name AS pipeline_name, (SELECT COUNT(*) FROM pipelines pp WHERE pp.tenant_id = s.tenant_id) AS pipeline_count
                                  FROM pipeline_stages s JOIN pipelines p ON p.tenant_id = s.tenant_id AND p.id = s.pipeline_id
                                  WHERE s.tenant_id = ? AND s.kind = 'open' ORDER BY p.is_default DESC, p.name, s.position", [$c->tenantId()])];
    }

    private function input(Ctx $c): array
    {
        $title = $c->req->input('title');
        Support::required($title, 'Bezeichnung');
        $amount = parse_money($c->req->input('amount'));
        if ($amount === null || $amount < 0) {
            throw new HttpException(422, 'Bitte einen gültigen Betrag angeben, z. B. 12.500,00.');
        }
        $currency = strtoupper($c->req->input('currency', 'EUR'));
        if (!preg_match('/^[A-Z]{3}$/', $currency)) {
            throw new HttpException(422, 'Ungültige Währung.');
        }
        $prob = $c->req->input('probability');
        if ($prob !== '' && (!ctype_digit($prob) || (int)$prob > 100)) {
            throw new HttpException(422, 'Die Wahrscheinlichkeit muss zwischen 0 und 100 liegen.');
        }
        $date = $c->req->input('expected_close_date');
        if ($date !== '' && !\DateTimeImmutable::createFromFormat('!Y-m-d', $date)) {
            throw new HttpException(422, 'Ungültiges Entscheidungsdatum.');
        }
        return [
            'title' => mb_substr($title, 0, 190), 'amount_cents' => $amount, 'currency' => $currency,
            'probability' => $prob === '' ? null : (int)$prob, 'expected_close_date' => $date ?: null,
            'next_action' => Support::str($c, 'next_action'),
            'next_action_at' => local_to_utc($c->req->input('next_action_at'), $c->tz()),
            'company_id' => Support::ref($c, 'company', $c->req->input('company_id')),
            'contact_id' => Support::ref($c, 'contact', $c->req->input('contact_id')),
        ];
    }
}
