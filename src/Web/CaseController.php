<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;
use App\Crm\Support;
use App\Service\Cases;
use App\Support\Notifications;

/** Kundenservice: Ticket-Warteschlange, Bearbeitung mit Verlauf, Antworten, interne Notizen, SLA. */
final class CaseController
{
    public function index(Ctx $c): Response
    {
        [$w, $p] = $c->authz()->scopeSql('case', 'read', 'x');
        $view = $c->req->q('view', 'open');
        match ($view) {
            'mine' => [$w .= " AND x.assignee_user_id = ? AND x.status IN ('new','open','pending')", $p[] = $c->userId()],
            'unassigned' => $w .= " AND x.assignee_user_id IS NULL AND x.status IN ('new','open','pending')",
            'breached' => $w .= " AND x.sla_breached = 1 AND x.status IN ('new','open','pending')",
            'resolved' => $w .= " AND x.status IN ('resolved','closed')",
            'all' => null,
            default => $w .= " AND x.status IN ('new','open','pending')",
        };
        $area = (int)$c->req->q('area');
        if ($area) {
            $w .= ' AND x.area_id = ?';
            $p[] = $area;
        }
        $q = $c->req->q('q');
        if ($q !== '') {
            $w .= " AND (LOWER(x.subject) LIKE LOWER(?) ESCAPE '!' OR x.number = ? OR LOWER(COALESCE(x.requester_email,'')) LIKE LOWER(?) ESCAPE '!')";
            array_push($p, Support::like($q), $q, Support::like($q));
        }
        $rows = $c->db()->all("SELECT x.*, u.name AS assignee_name, a.name AS area_name, co.name AS company_name FROM cases x
            LEFT JOIN users u ON u.id = x.assignee_user_id LEFT JOIN areas a ON a.tenant_id = x.tenant_id AND a.id = x.area_id
            LEFT JOIN companies co ON co.tenant_id = x.tenant_id AND co.id = x.company_id
            WHERE $w ORDER BY CASE x.priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END, COALESCE(x.resolution_due_at, x.created_at) LIMIT 300", $p);
        return $c->render('service/cases/index', ['title' => 'Tickets', 'rows' => $rows, 'tab' => $view, 'area' => $area, 'q' => $q,
            'areas' => $c->db()->all('SELECT id, name FROM areas WHERE tenant_id = ? ORDER BY position', [$c->tenantId()])]);
    }

    public function create(Ctx $c, array $row = [], ?string $error = null): Response
    {
        $row += ['priority' => 'normal', 'channel' => 'phone', 'contact_id' => $c->req->q('contact_id'), 'company_id' => $c->req->q('company_id')];
        return $c->render('service/cases/form', $this->vars($c, 'Neues Ticket', $row, $error, $c->authz()->scope('case', 'assign') > 0));
    }

    public function store(Ctx $c): Response
    {
        return Support::form($c, function () use ($c) {
            $d = $this->input($c);
            $own = Support::ownership($c, 'case');
            if ($c->authz()->scope('case', 'assign') > 0) {
                $d['assignee_user_id'] = Support::member($c, $c->req->input('assignee_user_id'));
            } else {
                $d['assignee_user_id'] = $c->userId();
            }
            $id = Cases::create($c->db(), $c->tenantId(), $c->userId(), $d + $own);
            Support::audit($c, 'case.created', 'case', $id);
            $c->flash('success', 'Ticket angelegt.');
            return $c->redirect($c->t("/cases/$id"));
        }, fn($err) => $this->create($c, $c->req->post, $err));
    }

    public function show(Ctx $c, ?string $error = null): Response
    {
        $case = $c->authz()->find('case', $c->id());
        $db = $c->db();
        $tid = $c->tenantId();
        $msgs = $db->all('SELECT m.*, u.name AS author FROM case_messages m LEFT JOIN users u ON u.id = m.author_user_id WHERE m.tenant_id = ? AND m.case_id = ? ORDER BY m.id', [$tid, $case['id']]);
        $ref = fn(string $res, ?int $id, string $col) => $id && $c->authz()->scope($res, 'read') ? $db->value("SELECT $col FROM " . \App\Authz\Authorizer::table($res) . ' WHERE tenant_id = ? AND id = ?', [$tid, $id]) : null;
        [$kw, $kp] = $c->authz()->scopeSql('kb', 'read', 'x');
        $words = array_slice(array_filter(preg_split('/\W+/u', mb_strtolower($case['subject'])) ?: [], fn($w) => mb_strlen($w) > 4), 0, 3);
        $kb = [];
        foreach ($words as $wd) {
            foreach ($db->all("SELECT x.id, x.title FROM kb_articles x WHERE $kw AND x.status = 'published' AND (LOWER(x.title) LIKE ? ESCAPE '!' OR LOWER(x.body) LIKE ? ESCAPE '!') LIMIT 3", [...$kp, Support::like($wd), Support::like($wd)]) as $a) {
                $kb[$a['id']] = $a;
            }
        }
        return $c->render('service/cases/show', ['title' => $case['number'] . ' · ' . $case['subject'], 'case' => $case, 'messages' => $msgs, 'error' => $error,
            'company' => $ref('company', $case['company_id'] ? (int)$case['company_id'] : null, 'name'),
            'contact' => $case['contact_id'] ? $db->one('SELECT id, first_name, last_name, email, phone FROM contacts WHERE tenant_id = ? AND id = ?', [$tid, $case['contact_id']]) : null,
            'contract' => $case['contract_id'] ? $db->one('SELECT id, number, title, status FROM contracts WHERE tenant_id = ? AND id = ?', [$tid, $case['contract_id']]) : null,
            'area' => $case['area_id'] ? $db->value('SELECT name FROM areas WHERE tenant_id = ? AND id = ?', [$tid, $case['area_id']]) : null,
            'assignee' => $case['assignee_user_id'] ? $db->value('SELECT name FROM users WHERE id = ?', [$case['assignee_user_id']]) : null,
            'members' => Support::members($c), 'areas' => $db->all('SELECT id, name FROM areas WHERE tenant_id = ? ORDER BY position', [$tid]),
            'kb' => array_values($kb), 'canEdit' => $c->authz()->can('case', 'update', $case), 'canAssign' => $c->authz()->can('case', 'assign', $case),
            'surveys' => $db->all('SELECT * FROM survey_responses WHERE tenant_id = ? AND case_id = ?', [$tid, $case['id']])]);
    }

    public function message(Ctx $c): Response
    {
        $case = $c->authz()->find('case', $c->id(), 'update');
        $body = $c->req->input('body');
        if ($body === '') {
            return $this->show($c, 'Bitte einen Text eingeben.');
        }
        if ($c->req->input('kind') === 'note') {
            Cases::message($c->db(), $c->tenantId(), (int)$case['id'], 'note', $c->userId(), $body);
            if ($case['status'] === 'new') {
                $c->db()->run("UPDATE cases SET status = 'open', version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ?", [utc_now(), $c->tenantId(), $case['id']]);
            }
            $c->flash('success', 'Interne Notiz gespeichert.');
        } else {
            Cases::reply($c->db(), $c->tenantId(), $case, $c->userId(), $body, $c->req->input('wait') === '1');
            $c->flash('success', 'Antwort gespeichert' . ($case['requester_email'] || $case['contact_id'] ? ' und zum Versand eingeplant.' : '.'));
        }
        return $c->redirect($c->t('/cases/' . $case['id']) . '#verlauf');
    }

    public function status(Ctx $c): Response
    {
        $case = $c->authz()->find('case', $c->id(), 'update');
        if (!Cases::setStatus($c->db(), $c->tenantId(), $case, $c->req->input('status'), $c->userId(), (int)$c->req->input('version'))) {
            throw new HttpException(409, 'Das Ticket wurde zwischenzeitlich geändert. Bitte neu laden.');
        }
        Support::audit($c, 'case.status', 'case', (int)$case['id'], ['to' => $c->req->input('status')]);
        $c->flash('success', 'Status: ' . Cases::STATUS[$c->req->input('status')] . '.');
        return $c->redirect($c->t('/cases/' . $case['id']));
    }

    /** Zuständigkeit, Priorität, Bereich – Prioritätswechsel berechnet SLA-Fristen neu. */
    public function update(Ctx $c): Response
    {
        $case = $c->authz()->find('case', $c->id(), 'update');
        $set = [];
        $prio = $c->req->input('priority');
        if ($prio !== '' && $prio !== $case['priority']) {
            if (!isset(Cases::PRIORITY[$prio])) {
                throw new HttpException(422, 'Ungültige Priorität.');
            }
            $set['priority'] = $prio;
            [$set['first_response_due_at'], $set['resolution_due_at']] = Cases::dueDates($c->db(), $c->tenantId(), $prio, $case['created_at']);
            $set['sla_breached'] = 0;
        }
        if (isset($c->req->post['assignee_user_id']) && $c->authz()->can('case', 'assign', $case)) {
            $uid = Support::member($c, $c->req->input('assignee_user_id'));
            if ($uid !== ($case['assignee_user_id'] ? (int)$case['assignee_user_id'] : null)) {
                $set['assignee_user_id'] = $uid;
                if ($uid && $uid !== $c->userId()) {
                    Notifications::add($c->db(), $c->tenantId(), $uid, 'Ticket zugewiesen: ' . $case['number'] . ' ' . $case['subject'], '/cases/' . $case['id']);
                }
            }
        }
        $area = (int)$c->req->input('area_id') ?: null;
        if (isset($c->req->post['area_id']) && $area !== ($case['area_id'] ? (int)$case['area_id'] : null)) {
            if ($area && !$c->db()->value('SELECT 1 FROM areas WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $area])) {
                throw new HttpException(422, 'Unbekannter Bereich.');
            }
            $set['area_id'] = $area;
        }
        if ($set && !Support::updateVersioned($c, 'cases', $case, $set)) {
            throw new HttpException(409, 'Das Ticket wurde zwischenzeitlich geändert. Bitte neu laden.');
        }
        $c->flash('success', 'Ticket aktualisiert.');
        return $c->redirect($c->t('/cases/' . $case['id']));
    }

    private function vars(Ctx $c, string $title, array $row, ?string $error, bool $canAssign): array
    {
        $tid = $c->tenantId();
        [$cw, $cp] = $c->authz()->scopeSql('contact', 'read', 'x');
        [$ow, $op] = $c->authz()->scopeSql('company', 'read', 'x');
        return ['title' => $title, 'row' => $row, 'error' => $error, 'canAssign' => $canAssign,
            'members' => array_column(array_map(fn($m) => ['id' => $m['id'], 'name' => $m['name'] ?: $m['email']], Support::members($c)), 'name', 'id'),
            'areas' => array_column($c->db()->all('SELECT id, name FROM areas WHERE tenant_id = ? ORDER BY position', [$tid]), 'name', 'id'),
            'contacts' => array_column(array_map(fn($r) => ['id' => $r['id'], 'name' => trim($r['first_name'] . ' ' . $r['last_name'])],
                $c->db()->all("SELECT x.id, x.first_name, x.last_name FROM contacts x WHERE $cw ORDER BY x.last_name LIMIT 1000", $cp)), 'name', 'id'),
            'companies' => array_column($c->db()->all("SELECT x.id, x.name FROM companies x WHERE $ow ORDER BY x.name LIMIT 1000", $op), 'name', 'id')];
    }

    private function input(Ctx $c): array
    {
        Support::required($c->req->input('subject'), 'Betreff');
        $prio = $c->req->input('priority');
        $channel = $c->req->input('channel');
        $area = (int)$c->req->input('area_id') ?: null;
        if ($area && !$c->db()->value('SELECT 1 FROM areas WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $area])) {
            throw new HttpException(422, 'Unbekannter Bereich.');
        }
        return ['subject' => $c->req->input('subject'), 'description' => Support::str($c, 'description', 20000),
            'priority' => isset(Cases::PRIORITY[$prio]) ? $prio : 'normal', 'channel' => isset(Cases::CHANNEL[$channel]) ? $channel : 'phone',
            'category' => Support::str($c, 'category', 60), 'area_id' => $area,
            'contact_id' => Support::ref($c, 'contact', $c->req->input('contact_id')), 'company_id' => Support::ref($c, 'company', $c->req->input('company_id')),
            'requester_email' => Support::optionalEmail($c->req->input('requester_email')), 'requester_name' => Support::str($c, 'requester_name')];
    }
}
