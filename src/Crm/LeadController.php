<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Ctx;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Response;

final class LeadController
{
    public const STATUS = ['new' => 'Neu', 'contacted' => 'Kontaktiert', 'qualified' => 'Qualifiziert', 'disqualified' => 'Disqualifiziert', 'converted' => 'Überführt'];
    public const PRIORITY = ['low' => 'Niedrig', 'normal' => 'Normal', 'high' => 'Hoch'];
    /** Erlaubte Übergänge (siehe docs/datenmodell.md) – "converted" nur über convert(). */
    public const TRANSITIONS = [
        'new' => ['contacted', 'qualified', 'disqualified'],
        'contacted' => ['qualified', 'disqualified', 'new'],
        'qualified' => ['contacted', 'disqualified'],
        'disqualified' => ['new'],
        'converted' => [],
    ];

    public function index(Ctx $c): Response
    {
        [$w, $p] = $c->authz()->scopeSql('lead', 'read', 'x');
        $status = $c->req->q('status', 'open');
        if ($status === 'open') {
            $w .= " AND x.status IN ('new','contacted','qualified')";
        } elseif (isset(self::STATUS[$status])) {
            $w .= ' AND x.status = ?';
            $p[] = $status;
        }
        if ($c->req->q('mine') === '1') {
            $w .= ' AND x.owner_user_id = ?';
            $p[] = $c->userId();
        }
        $q = $c->req->q('q');
        if ($q !== '') {
            $w .= " AND (x.title LIKE ? ESCAPE '!' OR x.company_name LIKE ? ESCAPE '!' OR x.contact_name LIKE ? ESCAPE '!')";
            array_push($p, Support::like($q), Support::like($q), Support::like($q));
        }
        $rows = $c->db()->all(
            "SELECT x.*, u.name AS owner_name FROM leads x LEFT JOIN users u ON u.id = x.owner_user_id
             WHERE $w ORDER BY CASE WHEN x.next_action_at IS NULL THEN 1 ELSE 0 END, x.next_action_at, x.created_at DESC LIMIT 500", $p
        );
        return $c->render('crm/leads/index', ['title' => 'Leads', 'rows' => $rows, 'status' => $status, 'q' => $q, 'mine' => $c->req->q('mine')]);
    }

    public function create(Ctx $c, array $row = [], ?string $error = null): Response
    {
        return $c->render('crm/leads/form', ['title' => 'Lead erfassen', 'row' => $row + ['priority' => 'normal'], 'error' => $error,
            'members' => Support::members($c), 'teams' => Support::teams($c), 'canAssign' => $c->authz()->scope('lead', 'assign') > 0],
            $error ? 422 : 200);
    }

    public function store(Ctx $c): Response
    {
        return Support::form($c, function () use ($c) {
            $data = $this->input($c) + Support::ownership($c, 'lead');
            $now = utc_now();
            $id = $c->db()->insert('leads', $data + ['tenant_id' => $c->tenantId(), 'status' => 'new', 'created_at' => $now, 'updated_at' => $now]);
            Support::audit($c, 'lead.created', 'lead', $id);
            \App\Workflow\Events::emit($c->db(), $c->tenantId(), $c->userId(), 'lead.created', 'lead', $id);
            $c->flash('success', 'Lead erfasst.');
            return $c->redirect($c->t("/leads/$id"));
        }, fn($err) => $this->create($c, $c->req->post, $err));
    }

    public function show(Ctx $c): Response
    {
        $row = $c->authz()->find('lead', $c->id());
        $db = $c->db();
        return $c->render('crm/leads/show', [
            'title' => $row['title'], 'row' => $row,
            'owner' => $row['owner_user_id'] ? $db->value('SELECT name FROM users WHERE id = ?', [$row['owner_user_id']]) : null,
            'timeline' => Support::timeline($c, 'lead_id', (int)$row['id']),
            'campaign' => $row['campaign_id'] && $c->authz()->can('campaign', 'read', ['id' => (int)$row['campaign_id'], 'tenant_id' => $c->tenantId()])
                ? $db->one('SELECT id, name FROM campaigns WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $row['campaign_id']]) : null,
            'consentLog' => $db->all('SELECT l.action, l.source, l.created_at, u.name AS actor FROM consent_log l LEFT JOIN users u ON u.id = l.actor_user_id
                                      WHERE l.tenant_id = ? AND l.lead_id = ? ORDER BY l.id DESC LIMIT 20', [$c->tenantId(), $row['id']]),
            'refs' => ['lead_id' => $row['id']], 'members' => Support::members($c),
            'canEdit' => $c->authz()->can('lead', 'update', $row),
            'canConvert' => $row['status'] === 'qualified' && $c->authz()->can('lead', 'update', $row) && $c->authz()->has('opportunity.create'),
        ]);
    }

    public function edit(Ctx $c, ?array $override = null, ?string $error = null): Response
    {
        $row = $c->authz()->find('lead', $c->id(), 'update');
        return $c->render('crm/leads/form', ['title' => 'Lead bearbeiten', 'row' => ($override ?? []) + $row, 'error' => $error,
            'members' => Support::members($c), 'teams' => Support::teams($c), 'canAssign' => $c->authz()->can('lead', 'assign', $row)],
            $error ? 422 : 200);
    }

    public function update(Ctx $c): Response
    {
        $row = $c->authz()->find('lead', $c->id(), 'update');
        return Support::form($c, function () use ($c, $row) {
            $data = $this->input($c) + Support::ownership($c, 'lead', $row);
            if (!Support::updateVersioned($c, 'leads', $row, $data)) {
                return $this->edit($c, null, 'Der Lead wurde zwischenzeitlich geändert. Bitte prüfen und erneut speichern.');
            }
            Support::audit($c, 'lead.updated', 'lead', (int)$row['id']);
            \App\Marketing\Scoring::recomputeLead($c->db(), $c->tenantId(), (int)$row['id']);   // Punkte und MQL-Stufe aktuell halten
            $c->flash('success', 'Änderungen gespeichert.');
            return $c->redirect($c->t('/leads/' . $row['id']));
        }, fn($err) => $this->edit($c, $c->req->post, $err));
    }

    public function status(Ctx $c): Response
    {
        $row = $c->authz()->find('lead', $c->id(), 'update');
        $to = $c->req->input('status');
        if (!in_array($to, self::TRANSITIONS[$row['status']] ?? [], true)) {
            throw new HttpException(422, 'Dieser Statuswechsel ist nicht möglich.');
        }
        $expected = $c->req->input('version') !== '' ? (int)$c->req->input('version') : (int)$row['version'];
        if ($c->db()->run('UPDATE leads SET status = ?, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ? AND version = ?',
            [$to, utc_now(), $c->tenantId(), $row['id'], $expected])->rowCount() !== 1) {
            throw new HttpException(409, 'Der Lead wurde zwischenzeitlich geändert. Bitte neu laden.');
        }
        Support::history($c, ['lead_id' => $row['id']], 'Status: ' . self::STATUS[$row['status']] . ' → ' . self::STATUS[$to]);
        Support::audit($c, 'lead.status', 'lead', (int)$row['id'], ['to' => $to]);
        \App\Workflow\Events::emit($c->db(), $c->tenantId(), $c->userId(), 'lead.status_changed', 'lead', (int)$row['id'], ['field' => 'status', 'from' => $row['status'], 'to' => $to]);
        $c->flash('success', 'Status geändert.');
        return $c->redirect($c->t('/leads/' . $row['id']));
    }

    /**
     * Lead → Verkaufschance. Transaktional und idempotent: ein zweiter Aufruf liefert dieselbe Chance.
     */
    public function convert(Ctx $c): Response
    {
        $lead = $c->authz()->find('lead', $c->id(), 'update');
        if ($lead['converted_opportunity_id']) {
            return $c->redirect($c->t('/opportunities/' . $lead['converted_opportunity_id']));
        }
        if ($lead['status'] !== 'qualified') {
            throw new HttpException(422, 'Nur qualifizierte Leads können überführt werden.');
        }
        $tid = $c->tenantId();
        $oppId = $c->db()->tx(function (Db $db) use ($c, $lead, $tid): int {
            $fresh = $db->one('SELECT * FROM leads WHERE tenant_id = ? AND id = ?', [$tid, $lead['id']]);
            if ($fresh['converted_opportunity_id']) {
                return (int)$fresh['converted_opportunity_id'];
            }
            $now = utc_now();
            $own = ['owner_user_id' => $lead['owner_user_id'] ?? $c->userId(), 'team_id' => $lead['team_id']];
            $companyId = $lead['company_id'] ? (int)$lead['company_id'] : null;
            if (!$companyId && $lead['company_name']) {
                [$w, $p] = $c->authz()->scopeSql('company', 'read', 'x');
                $companyId = (int)$db->value("SELECT x.id FROM companies x WHERE $w AND x.name = ?", [...$p, $lead['company_name']]) ?: null;
                if (!$companyId) {
                    $c->authz()->require('company.create');
                    $companyId = $db->insert('companies', ['tenant_id' => $tid, 'name' => $lead['company_name'], 'created_at' => $now, 'updated_at' => $now] + $own);
                }
            }
            $contactId = $lead['contact_id'] ? (int)$lead['contact_id'] : null;
            if (!$contactId && $lead['email']) {
                // Dublettenprüfung: vorhandenen, sichtbaren Kontakt mit derselben E-Mail verwenden
                $existing = Duplicates::contactByEmail($db, $tid, (string)$lead['email'], $c->authz()->scopeSql('contact', 'read', 'x'));
                if ($existing) {
                    $contactId = (int)$existing['id'];
                    $companyId ??= $existing['company_id'] ? (int)$existing['company_id'] : null;
                }
            }
            if (!$contactId && $lead['contact_name']) {
                $c->authz()->require('contact.create');
                $parts = preg_split('/\s+/', trim($lead['contact_name']));
                $last = array_pop($parts);
                $contactId = $db->insert('contacts', ['tenant_id' => $tid, 'company_id' => $companyId, 'first_name' => implode(' ', $parts),
                    'last_name' => $last, 'email' => $lead['email'], 'phone' => $lead['phone'], 'created_at' => $now, 'updated_at' => $now] + $own);
            }
            $stage = $db->one(
                "SELECT s.* FROM pipeline_stages s JOIN pipelines p ON p.tenant_id = s.tenant_id AND p.id = s.pipeline_id
                 WHERE s.tenant_id = ? AND p.is_default = 1 AND s.kind = 'open' ORDER BY s.position LIMIT 1", [$tid]
            );
            $oppId = $db->insert('opportunities', [
                'tenant_id' => $tid, 'title' => $lead['title'], 'company_id' => $companyId, 'contact_id' => $contactId,
                'lead_id' => $lead['id'], 'pipeline_id' => $stage['pipeline_id'], 'stage_id' => $stage['id'],
                'probability' => $stage['probability'], 'currency' => 'EUR', 'next_action' => $lead['next_action'],
                'next_action_at' => $lead['next_action_at'], 'created_at' => $now, 'updated_at' => $now,
            ] + $own);
            // Einwilligung des Leads geht mit dem Nachweis auf den Kontakt über (Widerruf hat Vorrang)
            if ($contactId && in_array($lead['email_consent'] ?? 'unknown', ['granted', 'revoked'], true)) {
                $cur = (string)$db->value('SELECT email_consent FROM contacts WHERE tenant_id = ? AND id = ?', [$tid, $contactId]);
                if ($cur !== 'revoked' && $cur !== $lead['email_consent']) {
                    \App\Marketing\Consent::set($db, $tid, $contactId, null, (string)$lead['email_consent'], 'übernommen aus Lead „' . mb_substr((string)$lead['title'], 0, 60) . '“', $c->userId());
                }
            }
            $db->run("UPDATE leads SET status = 'converted', converted_opportunity_id = ?, company_id = ?, contact_id = ?, version = version + 1, updated_at = ?
                      WHERE tenant_id = ? AND id = ? AND converted_opportunity_id IS NULL",
                [$oppId, $companyId, $contactId, $now, $tid, $lead['id']]);
            Support::history($c, ['lead_id' => $lead['id'], 'opportunity_id' => $oppId, 'company_id' => $companyId, 'contact_id' => $contactId],
                'Lead in Verkaufschance überführt');
            Support::audit($c, 'lead.converted', 'lead', (int)$lead['id'], ['opportunity_id' => $oppId]);
            return $oppId;
        });
        if (!$lead['converted_opportunity_id']) {
            \App\Workflow\Events::emit($c->db(), $c->tenantId(), $c->userId(), 'opportunity.created', 'opportunity', $oppId);
        }
        $c->flash('success', 'Lead in eine Verkaufschance überführt.');
        return $c->redirect($c->t("/opportunities/$oppId"));
    }

    private function input(Ctx $c): array
    {
        $title = $c->req->input('title');
        Support::required($title, 'Bezeichnung');
        $prio = $c->req->input('priority', 'normal');
        return [
            'title' => mb_substr($title, 0, 190), 'company_name' => Support::str($c, 'company_name'),
            'contact_name' => Support::str($c, 'contact_name'), 'email' => Support::optionalEmail($c->req->input('email')),
            'phone' => Support::str($c, 'phone', 60), 'source' => Support::str($c, 'source', 80),
            'priority' => isset(self::PRIORITY[$prio]) ? $prio : 'normal',
            'next_action' => Support::str($c, 'next_action'),
            'next_action_at' => local_to_utc($c->req->input('next_action_at'), $c->tz()),
            'notes' => Support::str($c, 'notes', 5000),
        ];
    }
}
