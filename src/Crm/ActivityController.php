<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;

final class ActivityController
{
    public const TYPES = ['task' => 'Aufgabe', 'call' => 'Anruf', 'meeting' => 'Meeting', 'email' => 'E-Mail (dokumentiert)', 'note' => 'Notiz', 'system' => 'System'];

    public function index(Ctx $c): Response
    {
        [$w, $p] = $c->authz()->scopeSql('activity', 'read', 'a');
        $view = $c->req->q('view', 'mine');
        $w .= ' AND ' . self::PLANNED;
        if ($view === 'done') {
            $w .= ' AND a.done_at IS NOT NULL AND a.assignee_user_id = ?';
            $p[] = $c->userId();
        } elseif ($view === 'unassigned') {
            $w .= ' AND a.done_at IS NULL AND a.assignee_user_id IS NULL';
        } elseif ($view === 'all') {
            $w .= ' AND a.done_at IS NULL';
        } else {
            $view = 'mine';
            $w .= ' AND a.done_at IS NULL AND a.assignee_user_id = ?';
            $p[] = $c->userId();
        }
        $rows = $c->db()->all(self::listSql($w) . ' ORDER BY CASE WHEN a.due_at IS NULL THEN 1 ELSE 0 END, a.due_at LIMIT 300', $p);
        return $c->render('crm/activities/index', ['title' => 'Aufgaben', 'rows' => $rows, 'tab' => $view]);
    }

    /** Aufgaben sowie geplante Anrufe und Termine (mit Fälligkeit). */
    public const PLANNED = "(a.type = 'task' OR (a.type IN ('call','meeting') AND a.due_at IS NOT NULL))";

    public static function listSql(string $where): string
    {
        return "SELECT a.*, u.name AS assignee_name, l.title AS lead_title, o.title AS opp_title, co.name AS company_name, pr.title AS project_title
                FROM activities a
                LEFT JOIN users u ON u.id = a.assignee_user_id
                LEFT JOIN leads l ON l.tenant_id = a.tenant_id AND l.id = a.lead_id
                LEFT JOIN opportunities o ON o.tenant_id = a.tenant_id AND o.id = a.opportunity_id
                LEFT JOIN companies co ON co.tenant_id = a.tenant_id AND co.id = a.company_id
                LEFT JOIN projects pr ON pr.tenant_id = a.tenant_id AND pr.id = a.project_id
                WHERE $where";
    }

    /** Aktivität zu einem Datensatz dokumentieren oder Aufgabe planen. */
    public function store(Ctx $c): Response
    {
        $type = $c->req->input('type', 'note');
        if (!isset(self::TYPES[$type]) || $type === 'system') {
            throw new HttpException(422, 'Unbekannte Aktivitätsart.');
        }
        $subject = $c->req->input('subject');
        if ($subject === '') {
            $c->flash('error', 'Bitte einen Betreff angeben.');
            return $c->redirect($this->back($c));
        }
        $refs = [];
        foreach (['company_id' => 'company', 'contact_id' => 'contact', 'lead_id' => 'lead', 'opportunity_id' => 'opportunity', 'project_id' => 'project'] as $col => $res) {
            $refs[$col] = Support::ref($c, $res, $c->req->input($col));
        }
        $assignee = $c->userId();
        if ($c->authz()->scope('activity', 'assign') > 0 && $c->req->input('assignee_user_id') !== '') {
            $assignee = Support::member($c, $c->req->input('assignee_user_id'));
        }
        $due = local_to_utc($c->req->input('due_at'), $c->tz());
        $now = utc_now();
        // Aufgaben sind immer geplant; Anrufe und Termine in der Zukunft (oder ausdrücklich vorgemerkt) ebenfalls
        $isTask = $type === 'task' || $c->req->input('plan') === '1'
            || (in_array($type, ['call', 'meeting'], true) && $due !== null && $due > $now);
        if ($isTask && $type !== 'task' && $due === null) {
            $c->flash('error', 'Für einen geplanten Anruf oder Termin bitte Datum und Uhrzeit angeben.');
            return $c->redirect($this->back($c));
        }
        $id = $c->db()->insert('activities', $refs + [
            'tenant_id' => $c->tenantId(), 'type' => $type, 'subject' => mb_substr($subject, 0, 190),
            'body' => Support::str($c, 'body', 10000), 'due_at' => $isTask ? $due : null,
            'done_at' => $isTask ? null : ($due ?? $now), 'priority' => in_array($c->req->input('priority'), ['low', 'normal', 'high'], true) ? $c->req->input('priority') : 'normal',
            'assignee_user_id' => $assignee, 'owner_user_id' => $c->userId(), 'team_id' => Support::defaultTeam($c),
            'created_at' => $now, 'updated_at' => $now,
        ]);
        Support::audit($c, 'activity.created', 'activity', $id);
        $c->flash('success', $isTask ? ($type === 'task' ? 'Aufgabe geplant.' : self::TYPES[$type] . ' geplant – erscheint in Aufgaben und auf der Startseite.') : 'Aktivität dokumentiert.');
        return $c->redirect($this->back($c));
    }

    public function done(Ctx $c): Response
    {
        $row = $c->authz()->find('activity', $c->id(), 'update');
        if ($row['done_at'] === null) {
            $c->db()->run('UPDATE activities SET done_at = ?, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ?',
                [utc_now(), utc_now(), $c->tenantId(), $row['id']]);
            Support::audit($c, 'activity.done', 'activity', (int)$row['id']);
        }
        $c->flash('success', 'Aufgabe erledigt.');
        return $c->redirect($this->back($c));
    }

    /** Rücksprung nur auf Pfade im eigenen Mandanten (kein Open Redirect). */
    /**
     * Einzelne E-Mail aus dem CRM an einen Kontakt oder Lead (persönliche Geschäftskorrespondenz, keine Werbung):
     * Versand über die Warteschlange, Eintrag im Verlauf. Sperrvermerk, Widerruf, abgelehnte Einwilligung und Sperrliste
     * verhindern den Versand; höchstens 50 Einzelmails je Person und Stunde.
     */
    public function mail(Ctx $c): Response
    {
        $kind = $c->params['kind'] === 'lead' ? 'lead' : 'contact';
        $row = $c->authz()->find($kind, $c->id());
        $back = $c->t('/' . $kind . 's/' . $row['id']);
        $subject = trim($c->req->input('subject'));
        $body = $c->req->input('body');
        if ($sid = (int)$c->req->input('snippet_id')) {
            // Ohne JavaScript: gewählten Textbaustein anhängen (nur heute gültige Vertriebsbausteine, E-036)
            $area = $kind === 'lead' && !empty($row['area_id']) ? (int)$row['area_id'] : null;
            $usable = array_column(\App\Support\Snippets::forUse($c->db(), $c->tenantId(), 'insert', 'sales', $area), 'body', 'id');
            $sn = \App\Support\Snippets::render((string)($usable[$sid] ?? throw new HttpException(422, 'Dieser Textbaustein ist nicht (mehr) gültig.')),
                ['agent' => (string)($c->user['name'] ?? '')] + \App\Support\Snippets::vars($c->db(), $c->tenantId(), [$kind . '_id' => (int)$row['id']]));
            if (!str_contains($body, trim($sn))) {
                $body = trim($body . "\n\n" . $sn);
            }
        }
        // Editor (E-038): bereinigtes HTML + Textfassung; ohne JavaScript kommt reiner Text an
        ['html' => $html, 'text' => $body] = \App\Support\RichText::fromInput($body);
        if ($subject === '' || $body === '' || mb_strlen($subject) > 190 || mb_strlen($body) > 20000 || strlen($html) > 200000) {
            $c->flash('error', 'Bitte Betreff und Text angeben.');
            return $c->redirect($back);
        }
        // Kein Versand bei Sperrvermerk, Widerruf, abgelehnter Einwilligung oder Adresse auf der Sperrliste (Abmeldung, Löschung)
        $blocked = !$row['email'] || !empty($row['do_not_contact']) || !empty($row['anonymized_at'])
            || in_array($row['email_consent'] ?? '', ['revoked', 'blocked'], true)
            || $c->db()->value('SELECT 1 FROM suppressions WHERE tenant_id = ? AND email_hash = ?', [$c->tenantId(), hash('sha256', mb_strtolower(trim((string)$row['email'])))]);
        if ($blocked) {
            $c->flash('error', 'An diese Person kann keine E-Mail gesendet werden (keine Adresse, Sperrvermerk, Widerruf oder Abmeldung).');
            return $c->redirect($back);
        }
        // Begrenzung gegen Massenversand über Einzelmails: höchstens 50 je Person und Stunde
        $recent = (int)$c->db()->value("SELECT COUNT(*) FROM audit_log WHERE tenant_id = ? AND actor_user_id = ? AND action = 'mail.sent' AND created_at >= ?",
            [$c->tenantId(), $c->userId(), gmdate('Y-m-d H:i:s', time() - 3600)]);
        if ($recent >= 50) {
            throw new HttpException(429, 'Zu viele Einzelmails in kurzer Zeit. Für Rundschreiben bitte eine Kampagne verwenden.');
        }
        $tid = $c->tenantId();
        $files = \App\Support\MailAttachments::collect($c, $kind, (int)$row['id']);
        $status = \App\Marketing\Messages::queue($c->db(), $tid, ['to_email' => (string)$row['email'], 'subject' => $subject, 'body' => $body,
            'body_html' => $html, 'attachment_ids' => $files, 'is_human' => true, $kind . '_id' => (int)$row['id']], false);
        $names = \App\Support\MailAttachments::names($c, $files);
        $now = utc_now();
        $c->db()->insert('activities', [
            'tenant_id' => $tid, 'type' => 'email', 'subject' => mb_substr('E-Mail: ' . $subject, 0, 190),
            'body' => $body . ($names ? "\n\nAnhänge: " . implode(', ', $names) : ''),
            'body_html' => $html . ($names ? '<p>Anhänge: ' . e(implode(', ', $names)) . '</p>' : ''),
            $kind . '_id' => (int)$row['id'], 'company_id' => $row['company_id'] ?? null, 'done_at' => $now,
            'owner_user_id' => $c->userId(), 'team_id' => Support::defaultTeam($c), 'created_at' => $now, 'updated_at' => $now,
        ]);
        Support::audit($c, 'mail.sent', $kind, (int)$row['id'], $files ? ['attachments' => count($files)] : []);
        $c->flash($status === 'in Warteschlange' ? 'success' : 'error', $status === 'in Warteschlange' ? 'E-Mail wird versendet.' : 'E-Mail nicht versendet (' . $status . ').');
        return $c->redirect($back);
    }

    private function back(Ctx $c): string
    {
        $b = $c->req->input('back');
        return str_starts_with($b, $c->t('')) && !str_contains($b, '//') ? $b : $c->t('/tasks');
    }
}
