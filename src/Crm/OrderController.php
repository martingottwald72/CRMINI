<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Ctx;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Response;

/** Aufträge entstehen idempotent aus gewonnenen Chancen – zusammen mit Beratungsprojekt und Übergabeaufgaben. */
final class OrderController
{
    public const STATUS = ['open' => 'Offen', 'in_progress' => 'In Durchführung', 'completed' => 'Abgeschlossen', 'cancelled' => 'Storniert'];
    public const TRANSITIONS = ['open' => ['in_progress', 'cancelled'], 'in_progress' => ['completed', 'cancelled'], 'completed' => [], 'cancelled' => []];
    public const HANDOVER_TASKS = [
        ['Übergabe Vertrieb → Beratung: Erwartungen und Ansprechpersonen dokumentieren', 2],
        ['Kickoff mit dem Kunden vorbereiten und terminieren', 5],
    ];

    public function index(Ctx $c): Response
    {
        [$w, $p] = $c->authz()->scopeSql('order', 'read', 'x');
        $rows = $c->db()->all(
            "SELECT x.*, co.name AS company_name, pr.id AS project_id FROM orders x
             LEFT JOIN companies co ON co.tenant_id = x.tenant_id AND co.id = x.company_id AND co.deleted_at IS NULL
             LEFT JOIN projects pr ON pr.tenant_id = x.tenant_id AND pr.order_id = x.id
             WHERE $w ORDER BY x.ordered_at DESC LIMIT 500", $p
        );
        return $c->render('crm/orders/index', ['title' => 'Aufträge', 'rows' => $rows]);
    }

    public function show(Ctx $c): Response
    {
        $o = $c->authz()->find('order', $c->id());
        $db = $c->db();
        [$wco, $pco] = $c->authz()->scopeSql('company', 'read', 'x');
        [$wpr, $ppr] = $c->authz()->scopeSql('project', 'read', 'x');
        return $c->render('crm/orders/show', [
            'title' => $o['number'] . ' · ' . $o['title'], 'o' => $o,
            'project' => $db->one("SELECT x.id, x.title, x.status FROM projects x WHERE $wpr AND x.order_id = ?", [...$ppr, $o['id']]),
            'quote' => $o['quote_id'] ? $db->one('SELECT q.id, q.number, v.version_no FROM quotes q LEFT JOIN quote_versions v ON v.tenant_id = q.tenant_id AND v.id = ? WHERE q.tenant_id = ? AND q.id = ?', [$o['quote_version_id'], $c->tenantId(), $o['quote_id']]) : null,
            'company' => $o['company_id'] ? $db->value("SELECT x.name FROM companies x WHERE $wco AND x.id = ?", [...$pco, $o['company_id']]) : null,
            'canEdit' => $c->authz()->can('order', 'update', $o),
        ] + self::invoiceData($c, $o));
    }

    /** Rechnungen zum Auftrag im Sichtbereich (E-039); null = kein Leserecht für Rechnungen. */
    private static function invoiceData(Ctx $c, array $o): array
    {
        if (!$c->authz()->scope('invoice', 'read')) {
            return ['invoices' => null, 'invoicedNet' => 0, 'canInvoice' => false];
        }
        [$w, $p] = $c->authz()->scopeSql('invoice', 'read', 'x');
        return [
            'invoices' => $c->db()->all("SELECT x.id, x.number, x.type_code, x.status, x.due_date, x.gross_cents, x.currency FROM invoices x WHERE $w AND x.order_id = ? ORDER BY x.id", [...$p, $o['id']]),
            'invoicedNet' => \App\Billing\Invoices::invoicedNet($c->db(), $c->tenantId(), (int)$o['id']),
            'canInvoice' => $c->authz()->has('invoice.create'),
        ];
    }

    /** Auftrag + Projekt aus gewonnener Chance. Wiederholung öffnet den vorhandenen Auftrag. */
    public function fromOpportunity(Ctx $c): Response
    {
        $opp = $c->authz()->find('opportunity', $c->id());
        $c->authz()->require('project.create');
        $tid = $c->tenantId();
        $existing = $c->db()->value('SELECT id FROM orders WHERE tenant_id = ? AND opportunity_id = ?', [$tid, $opp['id']]);
        if ($existing) {
            return $c->redirect($c->t("/orders/$existing"));
        }
        $kind = $c->db()->value('SELECT kind FROM pipeline_stages WHERE tenant_id = ? AND id = ?', [$tid, $opp['stage_id']]);
        if ($kind !== 'won') {
            throw new HttpException(422, 'Ein Auftrag kann nur aus einer gewonnenen Verkaufschance entstehen.');
        }
        try {
            $orderId = $c->db()->tx(fn(Db $db) => self::create($c, $db, $opp));
        } catch (\PDOException $e) {
            // Paralleler Doppelklick: UNIQUE(tenant_id, opportunity_id) greift → vorhandenen Auftrag öffnen
            $existing = $c->db()->value('SELECT id FROM orders WHERE tenant_id = ? AND opportunity_id = ?', [$tid, $opp['id']]);
            if ($existing && $c->db()->isUniqueViolation($e)) {
                return $c->redirect($c->t("/orders/$existing"));
            }
            if ($c->db()->isUniqueViolation($e)) {
                $orderId = $c->db()->tx(fn(Db $db) => self::create($c, $db, $opp)); // Nummernkonflikt: einmal wiederholen
            } else {
                throw $e;
            }
        }
        \App\Workflow\Events::emit($c->db(), $c->tenantId(), $c->userId(), 'order.created', 'order', (int)$orderId);
        $c->flash('success', 'Auftrag und Beratungsprojekt angelegt, Übergabeaufgaben geplant.');
        return $c->redirect($c->t("/orders/$orderId"));
    }

    /** Legt Auftrag, Projekt und Übergabeaufgaben an; Aufruf nur innerhalb einer Transaktion. */
    private static function create(Ctx $c, Db $db, array $opp): int
    {
        $tid = $c->tenantId();
        $now = utc_now();
        $quote = $db->one(
            "SELECT q.id, q.title, v.id AS version_id, v.amount_cents, v.currency, v.scope_text FROM quotes q
             JOIN quote_versions v ON v.tenant_id = q.tenant_id AND v.quote_id = q.id AND v.version_no = q.current_version
             WHERE q.tenant_id = ? AND q.opportunity_id = ? AND q.status = 'accepted' AND q.deleted_at IS NULL
             ORDER BY q.decided_at DESC LIMIT 1", [$tid, $opp['id']]
        );
        $own = ['owner_user_id' => $opp['owner_user_id'] ?? $c->userId(), 'team_id' => $opp['team_id']];
        $orderId = $db->insert('orders', [
            'tenant_id' => $tid, 'opportunity_id' => (int)$opp['id'], 'quote_id' => $quote['id'] ?? null,
            'quote_version_id' => $quote['version_id'] ?? null, 'company_id' => $opp['company_id'],
            'number' => Support::nextNumber($c, 'orders', 'AU'), 'title' => $opp['title'],
            'amount_cents' => (int)($quote['amount_cents'] ?? $opp['amount_cents']), 'currency' => $quote['currency'] ?? $opp['currency'],
            'status' => 'open', 'ordered_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ] + $own);
        $projectId = $db->insert('projects', [
            'tenant_id' => $tid, 'order_id' => $orderId, 'company_id' => $opp['company_id'], 'title' => $opp['title'],
            'scope_text' => $quote['scope_text'] ?? null, 'status' => 'planned', 'created_at' => $now, 'updated_at' => $now,
        ] + $own);
        foreach (self::HANDOVER_TASKS as [$subject, $days]) {
            $db->insert('activities', [
                'tenant_id' => $tid, 'type' => 'task', 'subject' => $subject, 'due_at' => gmdate('Y-m-d 08:00:00', time() + $days * 86400),
                'priority' => 'high', 'assignee_user_id' => $own['owner_user_id'], 'owner_user_id' => $c->userId(), 'team_id' => $own['team_id'],
                'project_id' => $projectId, 'company_id' => $opp['company_id'], 'opportunity_id' => (int)$opp['id'],
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        Support::history($c, ['opportunity_id' => $opp['id'], 'company_id' => $opp['company_id'], 'project_id' => $projectId],
            'Auftrag und Beratungsprojekt angelegt');
        Support::audit($c, 'order.created', 'order', $orderId, ['opportunity_id' => (int)$opp['id'], 'project_id' => $projectId]);
        return $orderId;
    }

    public function status(Ctx $c): Response
    {
        $o = $c->authz()->find('order', $c->id(), 'update');
        $to = $c->req->input('status');
        if (!in_array($to, self::TRANSITIONS[$o['status']] ?? [], true)) {
            throw new HttpException(422, 'Dieser Statuswechsel ist nicht möglich.');
        }
        $n = $c->db()->run('UPDATE orders SET status = ?, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ? AND status = ?',
            [$to, utc_now(), $c->tenantId(), $o['id'], $o['status']])->rowCount();
        if ($n !== 1) {
            $c->flash('error', 'Der Auftrag wurde zwischenzeitlich geändert. Bitte erneut prüfen.');
            return $c->redirect($c->t('/orders/' . $o['id']));
        }
        Support::audit($c, 'order.status', 'order', (int)$o['id'], ['to' => $to]);
        $c->flash('success', 'Auftragsstatus: ' . self::STATUS[$to] . '.');
        return $c->redirect($c->t('/orders/' . $o['id']));
    }
}
