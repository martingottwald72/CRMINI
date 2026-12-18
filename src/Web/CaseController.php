<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;
use App\Crm\Support;
use App\Core\Mailer;
use App\Marketing\Messages;
use App\Service\Cases;
use App\Service\Mailboxes;
use App\Support\Snippets;
use App\Support\Notifications;

/** Kundenservice: Ticket-Warteschlange, Bearbeitung mit Verlauf, Antworten, interne Notizen, SLA. */
final class CaseController
{
    public function index(Ctx $c): Response
    {
        // Ohne Cronjob: Servicepostfach beiläufig abrufen (höchstens alle 3 Minuten, kurze Zeitgrenze)
        Mailboxes::fetchIfDue($c->db(), new Mailer($c->app->cfg), $c->app->cfg, $c->tenantId());
        [$w, $p] = $c->authz()->scopeSql('case', 'read', 'x');
        $view = $c->req->q('view', 'open');
        match ($view) {
            'mine' => [$w .= " AND x.assignee_user_id = ? AND x.status IN ('new','open','pending')", $p[] = $c->userId()],
            'unassigned' => $w .= " AND x.assignee_user_id IS NULL AND x.status IN ('new','open','pending')",
            'breached' => $w .= " AND x.sla_breached = 1 AND x.status IN ('new','open','pending')",
            'reopened' => $w .= " AND x.reopen_count > 0 AND x.status IN ('new','open','pending')",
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
        return $c->render('service/cases/form', $this->vars($c, 'Neues Ticket', $row, $error, $c->authz()->scope('case', 'assign') > 0), $error ? 422 : 200);
    }

    public function store(Ctx $c): Response
    {
        return Support::form($c, function () use ($c) {
            $d = $this->input($c);
            $own = Support::ownership($c, 'case');
            if ($c->authz()->scope('case', 'assign') > 0) {
                $d['assignee_user_id'] = Support::member($c, $c->req->input('assignee_user_id'));
                Support::assertAssignable($c, 'case', $d['assignee_user_id']);
            } else {
                $d['assignee_user_id'] = $c->userId();
            }
            // ohne ausdrücklich gewähltes Team: Team des Bereichs (Sichtbereich und Teamberichte des Service), nicht das der anlegenden Person
            if (empty($c->req->post['team_id']) && !empty($d['area_id'])) {
                $areaTeam = $c->db()->value('SELECT default_team_id FROM areas WHERE tenant_id = ? AND id = ?', [$c->tenantId(), (int)$d['area_id']]);
                if ($areaTeam) {
                    $own['team_id'] = (int)$areaTeam;
                }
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
        $msgs = $db->all('SELECT m.*, u.name AS author, om.status AS mail_status, om.reason AS mail_reason FROM case_messages m LEFT JOIN users u ON u.id = m.author_user_id
            LEFT JOIN outbound_messages om ON om.tenant_id = m.tenant_id AND om.id = m.outbound_message_id
            WHERE m.tenant_id = ? AND m.case_id = ? ORDER BY m.id', [$tid, $case['id']]);
        [$kw, $kp] = $c->authz()->scopeSql('kb', 'read', 'x');
        $words = array_slice(array_filter(preg_split('/\W+/u', mb_strtolower($case['subject'])) ?: [], fn($w) => mb_strlen($w) > 4), 0, 3);
        $kb = [];
        foreach ($words as $wd) {
            foreach ($db->all("SELECT x.id, x.title FROM kb_articles x WHERE $kw AND x.status = 'published' AND (LOWER(x.title) LIKE ? ESCAPE '!' OR LOWER(x.body) LIKE ? ESCAPE '!') LIMIT 3", [...$kp, Support::like($wd), Support::like($wd)]) as $a) {
                $kb[$a['id']] = $a;
            }
        }
        return $c->render('service/cases/show', ['title' => $case['number'] . ' · ' . $case['subject'], 'case' => $case, 'messages' => $msgs, 'error' => $error,
            'company' => Support::visible($c, 'company', $case['company_id'], 'x.name')['name'] ?? null,
            'contact' => Support::visible($c, 'contact', $case['contact_id'], 'x.id, x.first_name, x.last_name, x.email, x.phone'),
            'contract' => Support::visible($c, 'contract', $case['contract_id'], 'x.id, x.number, x.title, x.status'),
            'area' => $case['area_id'] ? $db->value('SELECT name FROM areas WHERE tenant_id = ? AND id = ?', [$tid, $case['area_id']]) : null,
            'assignee' => $case['assignee_user_id'] ? $db->value('SELECT name FROM users WHERE id = ?', [$case['assignee_user_id']]) : null,
            'members' => Support::members($c), 'areas' => $db->all('SELECT id, name FROM areas WHERE tenant_id = ? ORDER BY position', [$tid]),
            'kb' => array_values($kb), 'canEdit' => $c->authz()->can('case', 'update', $case), 'canAssign' => $c->authz()->can('case', 'assign', $case),
            'surveys' => $db->all('SELECT * FROM survey_responses WHERE tenant_id = ? AND case_id = ?', [$tid, $case['id']]),
            'snippets' => Snippets::forUse($db, $tid, 'insert', 'service', $case['area_id'] ? (int)$case['area_id'] : null),
            'appended' => array_column(Snippets::forUse($db, $tid, 'append', 'service', $case['area_id'] ? (int)$case['area_id'] : null), 'title'),
            'contracts' => $this->contractOptions($c, $case),
            'mergedInto' => $case['merged_into_id'] ? Support::visible($c, 'case', $case['merged_into_id'], 'x.id, x.number, x.subject') : null,
            'canMerge' => $c->authz()->can('case', 'merge', $case) && !in_array($case['status'], ['closed'], true),
            'mailbox' => Mailboxes::forCase($db, $tid, $case)]);
    }

    public function message(Ctx $c): Response
    {
        $case = $c->authz()->find('case', $c->id(), 'update');
        $body = $c->req->input('body');
        if ($sid = (int)$c->req->input('snippet_id')) {
            // Ohne JavaScript: gewählten Textbaustein anhängen (mit JavaScript ist er bereits im Textfeld)
            // nur heute gültige Bausteine des Bereichs (E-036)
            $usable = array_column(Snippets::forUse($c->db(), $c->tenantId(), 'insert', 'service', $case['area_id'] ? (int)$case['area_id'] : null), 'body', 'id');
            $sn = $usable[$sid] ?? throw new HttpException(422, 'Dieser Textbaustein ist nicht (mehr) gültig.');
            if (!str_contains($body, trim(self::fillSnippet($c, $case, (string)$sn)))) {
                $body = trim($body . "\n\n" . self::fillSnippet($c, $case, (string)$sn));
            }
        }
        // Editor (E-038): bereinigtes HTML + Textfassung; ohne JavaScript kommt reiner Text an
        ['html' => $html, 'text' => $body] = \App\Support\RichText::fromInput($body);
        if ($body === '') {
            return $this->show($c, 'Bitte einen Text eingeben.');
        }
        if (mb_strlen($body) > 20000 || strlen($html) > 200000) {
            return $this->show($c, 'Der Text ist zu lang.');
        }
        if ($c->req->input('kind') === 'note') {
            $files = \App\Support\MailAttachments::names($c, \App\Support\MailAttachments::collect($c, 'case', (int)$case['id']));   // bei Notizen nur am Ticket ablegen
            if ($files) {
                $body .= "\n\nDateien: " . implode(', ', $files);
                $html .= '<p>Dateien: ' . e(implode(', ', $files)) . '</p>';
            }
            Cases::message($c->db(), $c->tenantId(), (int)$case['id'], 'note', $c->userId(), $body, null, null, ['body_html' => $html]);
            if ($case['status'] === 'new') {
                $c->db()->run("UPDATE cases SET status = 'open', version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ?", [utc_now(), $c->tenantId(), $case['id']]);
            }
            $c->flash('success', 'Interne Notiz gespeichert.');
        } else {
            // danach: Rückfrage (wartet, zählt als Rückfrage) | wartet auf Rückmeldung | offen lassen | gelöst (Antwort ist die Lösung)
            $then = $c->req->input('then') ?: ($c->req->input('wait') === '1' ? 'wait' : 'open');
            if (!in_array($then, ['question', 'wait', 'open', 'resolved'], true)) {
                throw new HttpException(422, 'Ungültige Auswahl.');
            }
            $db = $c->db();
            $outId = null;
            $files = \App\Support\MailAttachments::collect($c, 'case', (int)$case['id']);
            Cases::reply($db, $c->tenantId(), $case, $c->userId(), $body, in_array($then, ['question', 'wait'], true), null, $outId, $then === 'question',
                ['body_html' => $html, 'attachment_ids' => $files]);
            $sent = null;
            if ($outId) {
                // sofort versenden – nicht auf den Cronjob warten
                Messages::dispatch($db, new Mailer($c->app->cfg), (string)$c->app->cfg['url'], 1, $outId);
                $om = $db->one('SELECT status, reason FROM outbound_messages WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $outId]);
                $sent = (string)$om['status'];
            }
            if ($then === 'resolved') {
                $fresh = $db->one('SELECT * FROM cases WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $case['id']]);
                if (in_array('resolved', Cases::TRANSITIONS[$fresh['status']] ?? [], true)) {
                    Cases::setStatus($db, $c->tenantId(), $fresh, 'resolved', $c->userId(), null, $c->req->input('resolution') ?: $body);
                }
            }
            $c->flash($sent === 'failed' ? 'error' : 'success', match ($sent) {
                'sent' => 'Antwort versendet.',
                'failed' => 'Antwort gespeichert, der Versand ist fehlgeschlagen (' . ($om['reason'] ?? 'unbekannt') . '). Bitte Adresse und Postfach-Einstellungen prüfen.',
                'suppressed' => 'Antwort gespeichert (Testmandant: kein Versand).',
                null => 'Antwort gespeichert (keine E-Mail-Adresse – nur dokumentiert).',
                default => 'Antwort gespeichert und zum Versand eingeplant.',
            } . ($then === 'resolved' ? ' Ticket gelöst.' : ''));
        }
        return $c->redirect($c->t('/cases/' . $case['id']) . '#verlauf');
    }

    public function status(Ctx $c): Response
    {
        $case = $c->authz()->find('case', $c->id(), 'update');
        if (!Cases::setStatus($c->db(), $c->tenantId(), $case, $c->req->input('status'), $c->userId(), (int)$c->req->input('version'), $c->req->input('resolution') ?: null)) {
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
                Support::assertAssignable($c, 'case', $uid);
                $set['assignee_user_id'] = $uid;
                if ($uid && $uid !== $c->userId()) {
                    Notifications::add($c->db(), $c->tenantId(), $uid, 'Ticket zugewiesen: ' . $case['number'] . ' ' . $case['subject'], '/cases/' . $case['id']);
                }
            }
        }
        if (isset($c->req->post['contract_id'])) {
            $con = Support::ref($c, 'contract', $c->req->input('contract_id'));
            if ($con !== ($case['contract_id'] ? (int)$case['contract_id'] : null)) {
                $set['contract_id'] = $con;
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

    /** Platzhalter im Textbaustein füllen. */
    public static function fillSnippet(Ctx $c, array $case, string $text): string
    {
        $name = $case['requester_name'] ?: '';
        if (!$name && $case['contact_id']) {
            $k = $c->db()->one('SELECT first_name, last_name FROM contacts WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $case['contact_id']]);
            $name = trim(($k['first_name'] ?? '') . ' ' . ($k['last_name'] ?? ''));
        }
        $vars = Snippets::vars($c->db(), $c->tenantId(), ['contact_id' => $case['contact_id']]);
        return Snippets::render($text, ['name' => $name ?: 'Kundin, Kunde', 'ticket' => (string)$case['number'], 'agent' => (string)($c->user['name'] ?? '')] + $vars);
    }

    /** Verträge des Kunden im Sichtbereich (Zuordnung im Ticket). */
    private function contractOptions(Ctx $c, array $case): array
    {
        if (!$c->authz()->scope('contract', 'read') || (!$case['company_id'] && !$case['contact_id'])) {
            return [];
        }
        [$w, $p] = $c->authz()->scopeSql('contract', 'read', 'x');
        return $c->db()->all("SELECT x.id, x.number, x.title, x.status FROM contracts x WHERE $w AND (x.company_id = ? OR x.contact_id = ?) ORDER BY x.status = 'active' DESC, x.id DESC LIMIT 50",
            [...$p, (int)$case['company_id'], (int)$case['contact_id']]);
    }

    /** Ticket in ein anderes überführen: Verlauf, Dateien, Aufgaben wandern mit, dieses Ticket wird geschlossen. */
    public function merge(Ctx $c): Response
    {
        $case = $c->authz()->find('case', $c->id(), 'merge');
        $number = strtoupper(trim($c->req->input('target')));
        [$w, $p] = $c->authz()->scopeSql('case', 'update', 'x');
        $target = $c->db()->one("SELECT x.* FROM cases x WHERE $w AND x.number = ?", [...$p, $number]);
        if (!$target || (int)$target['id'] === (int)$case['id'] || $target['status'] === 'closed') {
            return $this->show($c, 'Zielticket nicht gefunden, geschlossen oder identisch. Bitte die Nummer eines offenen Tickets angeben (z. B. T-2026-001).');
        }
        // Nur Tickets derselben anfragenden Person zusammenführen – sonst sähe sie im Kundenportal fremde Nachrichten
        $person = fn(array $x) => $x['contact_id'] ? 'k' . $x['contact_id'] : ($x['requester_email'] ? 'm' . mb_strtolower(trim($x['requester_email'])) : null);
        $mail = fn(array $x) => $x['requester_email'] ? mb_strtolower(trim($x['requester_email'])) : null;
        if ($person($case) && $person($target) && $person($case) !== $person($target) && !($mail($case) && $mail($case) === $mail($target))) {
            return $this->show($c, 'Die Tickets stammen von verschiedenen Personen und lassen sich nicht zusammenführen. Bitte stattdessen verknüpfen oder getrennt beantworten.');
        }
        $tid = $c->tenantId();
        $c->db()->tx(function (\App\Core\Db $db) use ($c, $case, $target, $tid): void {
            $now = utc_now();
            $db->run('UPDATE case_messages SET case_id = ?, updated_at = ? WHERE tenant_id = ? AND case_id = ?', [$target['id'], $now, $tid, $case['id']]);
            $db->run("UPDATE attachments SET record_id = ? WHERE tenant_id = ? AND resource = 'case' AND record_id = ?", [$target['id'], $tid, $case['id']]);
            $db->run('UPDATE activities SET case_id = ? WHERE tenant_id = ? AND case_id = ?', [$target['id'], $tid, $case['id']]);
            $fill = [];
            foreach (['contact_id', 'company_id', 'contract_id', 'requester_email', 'requester_name'] as $f) {
                if (!$target[$f] && $case[$f]) {
                    $fill[$f] = $case[$f];
                }
            }
            if ($fill) {
                $db->update('cases', $fill + ['updated_at' => $now, 'version' => (int)$target['version'] + 1], 'tenant_id = ? AND id = ? AND version = ?', [$tid, $target['id'], (int)$target['version']]) === 1
                    ?: throw new HttpException(409, 'Das Zielticket wurde zwischenzeitlich geändert.');
            }
            Cases::message($db, $tid, (int)$target['id'], 'note', $c->userId(), "Ticket {$case['number']} („{$case['subject']}“) wurde hierher übernommen.");
            $n = $db->run("UPDATE cases SET status = 'closed', closed_at = ?, merged_into_id = ?, portal_token_hash = NULL, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ? AND version = ?",
                [$now, $target['id'], $now, $tid, $case['id'], (int)$c->req->input('version')])->rowCount();
            if ($n !== 1) {
                throw new HttpException(409, 'Das Ticket wurde zwischenzeitlich geändert. Bitte neu laden.');
            }
            Cases::message($db, $tid, (int)$case['id'], 'note', $c->userId(), "Zusammengeführt in {$target['number']}.");
        });
        Support::audit($c, 'case.merged', 'case', (int)$case['id'], ['into' => (int)$target['id']]);
        $c->flash('success', "Ticket in {$target['number']} zusammengeführt.");
        return $c->redirect($c->t('/cases/' . $target['id']));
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
            'companies' => array_column($c->db()->all("SELECT x.id, x.name FROM companies x WHERE $ow ORDER BY x.name LIMIT 1000", $op), 'name', 'id'),
            'contracts' => $c->authz()->scope('contract', 'read') ? (function () use ($c) {
                [$xw, $xp] = $c->authz()->scopeSql('contract', 'read', 'x');
                return array_column(array_map(fn($r) => ['id' => $r['id'], 'n' => $r['number'] . ' ' . $r['title'] . ($r['company'] ? ' (' . $r['company'] . ')' : '')],
                    $c->db()->all("SELECT x.id, x.number, x.title, co.name AS company FROM contracts x LEFT JOIN companies co ON co.tenant_id = x.tenant_id AND co.id = x.company_id
                                   WHERE $xw AND x.status IN ('active','notice_given','draft') ORDER BY x.number DESC LIMIT 500", $xp)), 'n', 'id');
            })() : []];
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
            'contract_id' => Support::ref($c, 'contract', $c->req->input('contract_id')),
            'requester_email' => Support::optionalEmail($c->req->input('requester_email')), 'requester_name' => Support::str($c, 'requester_name')];
    }
}
