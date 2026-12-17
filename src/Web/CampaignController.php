<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;
use App\Crm\Support;
use App\Marketing\Campaigns;
use App\Marketing\Segments;
use App\Workflow\Events;

/** Kampagnen: Planung, Zielgruppe, Ablauf-Designer (Workflow), Teilnehmer, Reaktionen, Erfolg. */
final class CampaignController
{
    public function index(Ctx $c): Response
    {
        [$w, $p] = $c->authz()->scopeSql('campaign', 'read', 'x');
        $status = $c->req->q('status', 'current');
        if ($status === 'current') {
            $w .= " AND x.status IN ('planned','active','paused')";
        } elseif (isset(Campaigns::STATUS[$status])) {
            $w .= ' AND x.status = ?';
            $p[] = $status;
        }
        $rows = $c->db()->all("SELECT x.*, u.name AS owner_name FROM campaigns x LEFT JOIN users u ON u.id = x.owner_user_id WHERE $w ORDER BY COALESCE(x.start_date, '9999') DESC, x.id DESC LIMIT 200", $p);
        $oppScope = $c->authz()->scopeSql('opportunity', 'read', 'o');
        foreach ($rows as &$r) {
            $r['stats'] = Campaigns::stats($c->db(), $c->tenantId(), $r, $oppScope);
        }
        return $c->render('marketing/campaigns/index', ['title' => 'Kampagnen', 'rows' => $rows, 'status' => $status]);
    }

    public function create(Ctx $c, array $row = [], ?string $error = null): Response
    {
        return $c->render('marketing/campaigns/form', $this->formVars($c, 'Neue Kampagne', $row + ['type' => 'email', 'status' => 'planned', 'currency' => 'EUR'], $error, true), $error ? 422 : 200);
    }

    public function store(Ctx $c): Response
    {
        return Support::form($c, function () use ($c) {
            $data = $this->input($c) + Support::ownership($c, 'campaign');
            $now = utc_now();
            $id = $c->db()->insert('campaigns', $data + ['tenant_id' => $c->tenantId(), 'status' => 'planned', 'created_at' => $now, 'updated_at' => $now]);
            Support::audit($c, 'campaign.created', 'campaign', $id);
            $c->flash('success', 'Kampagne angelegt. Legen Sie jetzt Ablauf und Teilnehmer fest.');
            return $c->redirect($c->t("/campaigns/$id"));
        }, fn($err) => $this->create($c, $c->req->post, $err));
    }

    public function show(Ctx $c): Response
    {
        $camp = $c->authz()->find('campaign', $c->id());
        $db = $c->db();
        $tid = $c->tenantId();
        $filter = $c->req->q('member', '');
        $mw = 'm.tenant_id = ? AND m.campaign_id = ?';
        $mp = [$tid, $camp['id']];
        if (isset(Campaigns::MEMBER_STATUS[$filter])) {
            $mw .= ' AND m.status = ?';
            $mp[] = $filter;
        }
        $members = $db->all("SELECT m.*, k.first_name, k.last_name, k.email AS contact_email, k.email_consent AS contact_consent, co.name AS company_name,
                l.title AS lead_title, l.contact_name, l.email AS lead_email, l.email_consent AS lead_consent
            FROM campaign_members m LEFT JOIN contacts k ON k.tenant_id = m.tenant_id AND k.id = m.contact_id
            LEFT JOIN companies co ON co.tenant_id = k.tenant_id AND co.id = k.company_id
            LEFT JOIN leads l ON l.tenant_id = m.tenant_id AND l.id = m.lead_id
            WHERE $mw ORDER BY m.updated_at DESC, m.id DESC LIMIT 300", $mp);
        // Nur Personen zeigen, die im eigenen Sichtbereich liegen
        foreach (['contact_id' => 'contact', 'lead_id' => 'lead'] as $col => $res) {
            $ids = array_values(array_filter(array_map(fn($m) => (int)$m[$col], $members)));
            $visible = [];
            if ($ids && $c->authz()->scope($res, 'read')) {
                [$w, $p] = $c->authz()->scopeSql($res, 'read', 'x');
                $visible = array_flip(array_map('intval', array_column($db->all('SELECT x.id FROM ' . \App\Authz\Authorizer::table($res) . " x WHERE $w AND x.id IN (" . \App\Core\Db::placeholders(count($ids)) . ')', [...$p, ...$ids]), 'id')));
            }
            foreach ($members as &$m) {
                if ($m[$col] && !isset($visible[(int)$m[$col]])) {
                    $m['hidden'] = true;
                    foreach (['first_name', 'last_name', 'contact_email', 'company_name', 'lead_title', 'contact_name', 'lead_email'] as $k) {
                        $m[$k] = null;
                    }
                }
            }
            unset($m);
        }
        return $c->render('marketing/campaigns/show', [
            'title' => $camp['name'], 'camp' => $camp, 'stats' => Campaigns::stats($db, $tid, $camp, $c->authz()->scopeSql('opportunity', 'read', 'o')), 'steps' => Campaigns::steps($db, $tid, (int)$camp['id']), 'ab' => Campaigns::abStats($db, $tid, (int)$camp['id']),
            'seats' => $db->one("SELECT SUM(CASE WHEN status IN ('registered','attended') THEN 1 ELSE 0 END) AS taken, SUM(CASE WHEN status = 'waitlisted' THEN 1 ELSE 0 END) AS waiting,
                                 SUM(CASE WHEN status = 'attended' THEN 1 ELSE 0 END) AS attended FROM campaign_members WHERE tenant_id = ? AND campaign_id = ?", [$tid, $camp['id']]),
            'members' => $members, 'filter' => $filter,
            'templates' => $db->all('SELECT id, name FROM message_templates WHERE tenant_id = ? ORDER BY name', [$tid]),
            'segments' => $db->all('SELECT id, name, entity FROM segments WHERE tenant_id = ? ORDER BY name', [$tid]),
            'segment' => $camp['segment_id'] ? $db->one('SELECT * FROM segments WHERE tenant_id = ? AND id = ?', [$tid, $camp['segment_id']]) : null,
            'owner' => $camp['owner_user_id'] ? $db->value('SELECT name FROM users WHERE id = ?', [$camp['owner_user_id']]) : null,
            'canEdit' => $c->authz()->can('campaign', 'update', $camp), 'canSend' => $c->authz()->has('marketing.send'),
            'timeline' => $db->all("SELECT a.* FROM activities a WHERE a.tenant_id = ? AND a.campaign_id = ? AND a.deleted_at IS NULL ORDER BY a.id DESC LIMIT 20", [$tid, $camp['id']]),
        ]);
    }

    public function edit(Ctx $c, ?array $override = null, ?string $error = null): Response
    {
        $row = $c->authz()->find('campaign', $c->id(), 'update');
        $row = ($override ?? []) + $row;
        foreach (['budget_cents' => 'budget', 'actual_cost_cents' => 'actual_cost', 'expected_revenue_cents' => 'expected_revenue'] as $k => $f) {
            $row[$f] ??= cents_input($row[$k]);
        }
        if (!isset($override['event_start'])) {
            $row['event_start'] = utc_to_local_input($row['event_start'] ?? null, $c->tz());
        }
        return $c->render('marketing/campaigns/form', $this->formVars($c, 'Kampagne bearbeiten', $row, $error, $c->authz()->can('campaign', 'assign', $row)));
    }

    public function update(Ctx $c): Response
    {
        $row = $c->authz()->find('campaign', $c->id(), 'update');
        return Support::form($c, function () use ($c, $row) {
            $data = $this->input($c) + Support::ownership($c, 'campaign', $row);
            if (!Support::updateVersioned($c, 'campaigns', $row, $data)) {
                return $this->edit($c, $c->req->post, 'Die Kampagne wurde zwischenzeitlich geändert. Bitte prüfen und erneut speichern.');
            }
            $promoted = Campaigns::promoteWaitlist($c->db(), $c->tenantId(), (int)$row['id'], $c->userId());   // mehr Plätze → Warteliste rückt nach
            $c->flash('success', 'Änderungen gespeichert.' . ($promoted ? " $promoted Person(en) von der Warteliste nachgerückt." : ''));
            return $c->redirect($c->t('/campaigns/' . $row['id']));
        }, fn($err) => $this->edit($c, $c->req->post, $err));
    }

    /** Start / Pause / Abschluss. Start braucht zusätzlich marketing.send. */
    public function status(Ctx $c): Response
    {
        $camp = $c->authz()->find('campaign', $c->id(), 'update');
        $to = $c->req->input('status');
        $allowed = ['planned' => ['active', 'cancelled'], 'active' => ['paused', 'completed'], 'paused' => ['active', 'completed', 'cancelled'], 'completed' => [], 'cancelled' => []];
        if (!in_array($to, $allowed[$camp['status']] ?? [], true)) {
            throw new HttpException(422, 'Dieser Statuswechsel ist nicht möglich.');
        }
        if ($to === 'active') {
            $c->authz()->require('marketing.send');
            if (!Campaigns::steps($c->db(), $c->tenantId(), (int)$camp['id'])) {
                $c->flash('error', 'Bitte zuerst den Ablauf (mindestens einen Schritt) festlegen.');
                return $c->redirect($c->t('/campaigns/' . $camp['id']));
            }
            Campaigns::activate($c->db(), $c->tenantId(), (int)$camp['id']);
        } else {
            $c->db()->run('UPDATE campaigns SET status = ?, end_date = CASE WHEN ? = \'completed\' THEN COALESCE(end_date, ?) ELSE end_date END, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ?',
                [$to, $to, gmdate('Y-m-d'), utc_now(), $c->tenantId(), $camp['id']]);
        }
        Support::audit($c, 'campaign.status', 'campaign', (int)$camp['id'], ['to' => $to]);
        $c->flash('success', 'Kampagne: ' . Campaigns::STATUS[$to] . '.');
        return $c->redirect($c->t('/campaigns/' . $camp['id']));
    }

    // ---------------------------------------------------------------- Ablauf-Designer

    public function addStep(Ctx $c): Response
    {
        $camp = $c->authz()->find('campaign', $c->id(), 'update');
        $type = $c->req->input('type');
        try {
            $cfg = Campaigns::validateStep($type, $c->req->post);
        } catch (HttpException $e) {
            $c->flash('error', $e->getMessage());
            return $c->redirect($c->t('/campaigns/' . $camp['id']) . '#ablauf');
        }
        $tid = $c->tenantId();
        $pos = (int)$c->db()->value('SELECT COALESCE(MAX(position), 0) FROM campaign_steps WHERE tenant_id = ? AND campaign_id = ?', [$tid, $camp['id']]) + 1;
        $name = Support::str($c, 'name', 120) ?? Campaigns::STEP_TYPES[$type][0];
        $c->db()->insert('campaign_steps', ['tenant_id' => $tid, 'campaign_id' => (int)$camp['id'], 'position' => $pos, 'name' => $name, 'type' => $type,
            'config' => json_encode($cfg, JSON_UNESCAPED_UNICODE), 'created_at' => utc_now(), 'updated_at' => utc_now()]);
        $c->flash('success', 'Schritt hinzugefügt.');
        return $c->redirect($c->t('/campaigns/' . $camp['id']) . '#ablauf');
    }

    public function stepAction(Ctx $c): Response
    {
        $camp = $c->authz()->find('campaign', $c->id(), 'update');
        $tid = $c->tenantId();
        $steps = $c->db()->all('SELECT id, position FROM campaign_steps WHERE tenant_id = ? AND campaign_id = ? ORDER BY position, id', [$tid, $camp['id']]);
        $ids = array_map('intval', array_column($steps, 'id'));
        $i = array_search($c->id('sid'), $ids, true);
        if ($i === false) {
            throw new HttpException(404, 'Schritt nicht gefunden.');
        }
        $act = $c->req->input('action');
        if ($act === 'delete') {
            if ($camp['status'] === 'active') {
                $c->flash('error', 'Bitte die Kampagne pausieren, bevor Schritte entfernt werden.');
                return $c->redirect($c->t('/campaigns/' . $camp['id']) . '#ablauf');
            }
            $c->db()->run('DELETE FROM campaign_steps WHERE tenant_id = ? AND id = ?', [$tid, $ids[$i]]);
            array_splice($ids, $i, 1);
        } elseif ($act === 'up' && $i > 0) {
            [$ids[$i - 1], $ids[$i]] = [$ids[$i], $ids[$i - 1]];
        } elseif ($act === 'down' && $i < count($ids) - 1) {
            [$ids[$i + 1], $ids[$i]] = [$ids[$i], $ids[$i + 1]];
        }
        foreach ($ids as $pos => $sid) {
            $c->db()->run('UPDATE campaign_steps SET position = ?, updated_at = ? WHERE tenant_id = ? AND id = ?', [$pos + 1, utc_now(), $tid, $sid]);
        }
        return $c->redirect($c->t('/campaigns/' . $camp['id']) . '#ablauf');
    }

    // ---------------------------------------------------------------- Teilnehmer

    public function enroll(Ctx $c): Response
    {
        $camp = $c->authz()->find('campaign', $c->id(), 'update');
        $tid = $c->tenantId();
        $contactIds = $leadIds = [];
        $segId = (int)$c->req->input('segment_id');
        if ($segId) {
            $seg = $c->db()->one('SELECT * FROM segments WHERE tenant_id = ? AND id = ?', [$tid, $segId]) ?? throw new HttpException(422, 'Unbekanntes Segment.');
            $ids = Segments::ids($c->db(), $tid, $seg, $c->authz()->scopeSql($seg['entity'], 'read', 'x'));
            $seg['entity'] === 'lead' ? $leadIds = $ids : $contactIds = $ids;
            if (!$camp['segment_id']) {
                $c->db()->run('UPDATE campaigns SET segment_id = ?, updated_at = ? WHERE tenant_id = ? AND id = ?', [$segId, utc_now(), $tid, $camp['id']]);
            }
        }
        foreach ($c->req->inputIds('contact_ids') as $id) {
            if ($c->authz()->can('contact', 'read', ['id' => $id, 'tenant_id' => $tid])) {
                $contactIds[] = $id;
            }
        }
        foreach ($c->req->inputIds('lead_ids') as $id) {
            if ($c->authz()->can('lead', 'read', ['id' => $id, 'tenant_id' => $tid])) {
                $leadIds[] = $id;
            }
        }
        $n = Campaigns::enroll($c->db(), $tid, (int)$camp['id'], $contactIds, $leadIds, $segId ? 'segment' : 'manual');
        $c->flash('success', "$n Teilnehmer hinzugefügt" . ($n < count($contactIds) + count($leadIds) ? ' (bereits enthaltene übersprungen)' : '') . '.');
        return $c->redirect($c->t('/campaigns/' . $camp['id']) . '#teilnehmer');
    }

    public function memberStatus(Ctx $c): Response
    {
        $camp = $c->authz()->find('campaign', $c->id(), 'update');
        $m = $c->db()->one('SELECT * FROM campaign_members WHERE tenant_id = ? AND campaign_id = ? AND id = ?', [$c->tenantId(), $camp['id'], $c->id('mid')]);
        if (!$m || !Campaigns::memberVisible($c->authz(), $c->tenantId(), $m)) {
            throw new HttpException(404, 'Teilnehmer nicht gefunden.');
        }
        $mid = (int)$m['id'];
        $to = $c->req->input('status');
        if (!in_array($to, Campaigns::MANUAL_STATUS, true)) {
            throw new HttpException(422, 'Ungültiger Status.');
        }
        $wasSeat = in_array($m['status'], ['registered', 'attended'], true);
        $to = Campaigns::changeStatus($c->db(), $c->tenantId(), $mid, $to, $c->userId());
        $promoted = $wasSeat && !in_array($to, ['registered', 'attended'], true)
            ? (int)$c->db()->value("SELECT COUNT(*) FROM campaign_events WHERE tenant_id = ? AND type = 'waitlist_promoted' AND created_at >= ? AND member_id IN (SELECT id FROM campaign_members WHERE tenant_id = ? AND campaign_id = ?)",
                [$c->tenantId(), gmdate('Y-m-d H:i:s', time() - 5), $c->tenantId(), $camp['id']]) : 0;
        $c->flash('success', 'Status: ' . Campaigns::MEMBER_STATUS[$to] . '.' . ($to === 'waitlisted' && $c->req->input('status') === 'registered' ? ' Die Veranstaltung ist ausgebucht – auf die Warteliste gesetzt.' : '')
            . ($promoted ? " $promoted Person(en) von der Warteliste nachgerückt." : ''));
        return $c->redirect($c->t('/campaigns/' . $camp['id']) . '#teilnehmer');
    }

    /** Reaktion → Verkaufschance (Kontakt) bzw. Lead öffnen. Konversion wird der Kampagne zugerechnet. */
    public function memberConvert(Ctx $c): Response
    {
        $camp = $c->authz()->find('campaign', $c->id(), 'read');
        $c->authz()->require('opportunity.create');
        $tid = $c->tenantId();
        $m = $c->db()->one('SELECT * FROM campaign_members WHERE tenant_id = ? AND campaign_id = ? AND id = ?', [$tid, $camp['id'], $c->id('mid')]) ?? throw new HttpException(404, 'Teilnehmer nicht gefunden.');
        if (!Campaigns::memberVisible($c->authz(), $tid, $m)) {
            throw new HttpException(404, 'Teilnehmer nicht gefunden.');
        }
        if ($m['converted_opportunity_id']) {
            return $c->redirect($c->t('/opportunities/' . $m['converted_opportunity_id']));
        }
        if ($m['lead_id']) {
            $c->db()->run('UPDATE leads SET campaign_id = COALESCE(campaign_id, ?), updated_at = ? WHERE tenant_id = ? AND id = ?', [$camp['id'], utc_now(), $tid, $m['lead_id']]);
            $c->flash('info', 'Qualifizieren und überführen Sie den Lead – die Chance wird der Kampagne zugerechnet.');
            return $c->redirect($c->t('/leads/' . $m['lead_id']));
        }
        $contact = $c->authz()->find('contact', (int)$m['contact_id']);
        $stage = $c->db()->one("SELECT s.* FROM pipeline_stages s JOIN pipelines p ON p.tenant_id = s.tenant_id AND p.id = s.pipeline_id
            WHERE s.tenant_id = ? AND p.is_default = 1 AND s.kind = 'open' ORDER BY s.position LIMIT 1", [$tid]);
        $now = utc_now();
        $oid = $c->db()->insert('opportunities', ['tenant_id' => $tid, 'title' => mb_substr($camp['name'] . ': ' . trim($contact['first_name'] . ' ' . $contact['last_name']), 0, 190),
            'company_id' => $contact['company_id'], 'contact_id' => $contact['id'], 'pipeline_id' => $stage['pipeline_id'], 'stage_id' => $stage['id'],
            'probability' => $stage['probability'], 'currency' => 'EUR', 'campaign_id' => $camp['id'], 'created_at' => $now, 'updated_at' => $now]
            + Support::ownership($c, 'opportunity'));
        Events::emit($c->db(), $tid, $c->userId(), 'opportunity.created', 'opportunity', $oid);
        $c->flash('success', 'Verkaufschance angelegt und der Kampagne zugerechnet.');
        return $c->redirect($c->t("/opportunities/$oid"));
    }

    private function formVars(Ctx $c, string $title, array $row, ?string $error, bool $canAssign): array
    {
        $tid = $c->tenantId();
        return ['title' => $title, 'row' => $row, 'error' => $error, 'canAssign' => $canAssign, 'members' => Support::members($c), 'teams' => Support::teams($c),
            'segments' => array_column($c->db()->all('SELECT id, name FROM segments WHERE tenant_id = ? ORDER BY name', [$tid]), 'name', 'id'),
            'areas' => array_column($c->db()->all('SELECT id, name FROM areas WHERE tenant_id = ? ORDER BY position', [$tid]), 'name', 'id')];
    }

    private function input(Ctx $c): array
    {
        $name = $c->req->input('name');
        Support::required($name, 'Name');
        $type = $c->req->input('type');
        if (!isset(Campaigns::TYPES[$type])) {
            throw new HttpException(422, 'Bitte eine Kampagnenart wählen.');
        }
        $money = [];
        foreach (['budget' => 'Budget', 'actual_cost' => 'Ist-Kosten', 'expected_revenue' => 'erwarteter Umsatz'] as $f => $label) {
            $v = parse_money($c->req->input($f));
            if ($v === null || $v < 0) {
                throw new HttpException(422, "Ungültiger Betrag: $label.");
            }
            $money[$f . '_cents'] = $v;
        }
        $start = Support::optionalDate($c->req->input('start_date'), 'Start');
        $end = Support::optionalDate($c->req->input('end_date'), 'Ende');
        if ($start && $end && $end < $start) {
            throw new HttpException(422, 'Das Ende liegt vor dem Start.');
        }
        $seg = (int)$c->req->input('segment_id') ?: null;
        if ($seg && !$c->db()->value('SELECT 1 FROM segments WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $seg])) {
            throw new HttpException(422, 'Unbekanntes Segment.');
        }
        $area = (int)$c->req->input('area_id') ?: null;
        if ($area && !$c->db()->value('SELECT 1 FROM areas WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $area])) {
            throw new HttpException(422, 'Unbekannter Bereich.');
        }
        $cap = $c->req->input('capacity');
        if ($cap !== '' && ((int)$cap < 1 || (int)$cap > 100000)) {
            throw new HttpException(422, 'Kapazität zwischen 1 und 100.000 Plätzen oder leer lassen.');
        }
        return ['name' => mb_substr($name, 0, 190), 'type' => $type, 'objective' => Support::str($c, 'objective', 255),
            'description' => Support::str($c, 'description', 20000), 'start_date' => $start, 'end_date' => $end, 'segment_id' => $seg, 'area_id' => $area,
            'event_start' => local_to_utc($c->req->input('event_start'), $c->tz()), 'event_location' => Support::str($c, 'event_location'),
            'capacity' => $cap === '' ? null : (int)$cap, 'auto_enroll' => $seg && $c->req->input('auto_enroll') === '1' ? 1 : 0,
            'auto_enroll_user_id' => $seg && $c->req->input('auto_enroll') === '1' ? $c->userId() : null] + $money;
    }
}
