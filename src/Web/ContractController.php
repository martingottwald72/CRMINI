<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;
use App\Crm\Support;
use App\Sales\Contracts;

/** Verträge: Laufzeiten, Kündigungsfristen, Verlängerungen, Kündigung – Grundlage für Kundenpflege und MRR. */
final class ContractController
{
    public function index(Ctx $c): Response
    {
        [$w, $p] = $c->authz()->scopeSql('contract', 'read', 'x');
        $view = $c->req->q('view', 'active');
        if ($view === 'renewal') {
            $w .= " AND x.status = 'active' AND x.end_date IS NOT NULL AND x.end_date <= ?";
            $p[] = gmdate('Y-m-d', time() + 120 * 86400);
        } elseif ($view === 'active') {
            $w .= " AND x.status IN ('active','notice_given','draft')";
        } elseif ($view === 'ended') {
            $w .= " AND x.status IN ('cancelled','expired')";
        }
        $rows = $c->db()->all("SELECT x.*, co.name AS company_name FROM contracts x LEFT JOIN companies co ON co.tenant_id = x.tenant_id AND co.id = x.company_id
            WHERE $w ORDER BY COALESCE(x.end_date, '9999-12-31'), x.id LIMIT 500", $p);
        $mrr = array_sum(array_map([Contracts::class, 'mrr'], array_filter($rows, fn($r) => $r['status'] === 'active')));
        return $c->render('sales/contracts/index', ['title' => 'Verträge', 'rows' => $rows, 'tab' => $view, 'mrr' => $mrr]);
    }

    public function create(Ctx $c, array $row = [], ?string $error = null): Response
    {
        $tid = $c->tenantId();
        $orderId = (int)($row['order_id'] ?? $c->req->q('order_id'));
        if ($orderId && empty($row['title'])) {
            $o = $c->authz()->find('order', $orderId);
            $row += ['title' => $o['title'], 'company_id' => $o['company_id'], 'value' => cents_input($o['amount_cents']), 'billing_interval' => 'one_time', 'order_id' => $orderId];
        }
        $row += ['start_date' => gmdate('Y-m-d'), 'renewal_term_months' => 12, 'notice_period_days' => 90, 'auto_renew' => 1, 'billing_interval' => 'monthly',
            'company_id' => $c->req->q('company_id')];
        return $c->render('sales/contracts/form', $this->vars($c, 'Neuer Vertrag', $row, $error));
    }

    public function store(Ctx $c): Response
    {
        return Support::form($c, function () use ($c) {
            $d = $this->input($c);
            $orderId = (int)$c->req->input('order_id') ?: null;
            if ($orderId) {
                $c->authz()->find('order', $orderId);
                $d['order_id'] = $orderId;
            }
            $id = Contracts::create($c->db(), $c->tenantId(), $c->userId(), $d + Support::ownership($c, 'contract'));
            Support::audit($c, 'contract.created', 'contract', $id);
            $c->flash('success', 'Vertrag angelegt.');
            return $c->redirect($c->t("/contracts/$id"));
        }, fn($err) => $this->create($c, $c->req->post, $err));
    }

    public function show(Ctx $c, ?string $error = null): Response
    {
        $x = $c->authz()->find('contract', $c->id());
        $db = $c->db();
        $tid = $c->tenantId();
        [$cw, $cp] = $c->authz()->scopeSql('case', 'read', 'k');
        return $c->render('sales/contracts/show', ['title' => $x['number'] . ' · ' . $x['title'], 'x' => $x, 'error' => $error,
            'company' => Support::visible($c, 'company', $x['company_id'], 'x.name')['name'] ?? null,
            'product' => Support::visible($c, 'product', $x['product_id'], 'x.name')['name'] ?? null,
            'order' => Support::visible($c, 'order', $x['order_id'], 'x.id, x.number'),
            'renewal' => Support::visible($c, 'opportunity', $x['renewal_opportunity_id'], 'x.id, x.title'),
            'cases' => $db->all("SELECT k.id, k.number, k.subject, k.status FROM cases k WHERE $cw AND k.contract_id = ? ORDER BY k.id DESC LIMIT 20", [...$cp, $x['id']]),
            'canEdit' => $c->authz()->can('contract', 'update', $x), 'deadline' => Contracts::noticeDeadline($x), 'mrr' => Contracts::mrr($x),
            'history' => $db->all("SELECT a.action, a.meta, a.created_at, u.name AS actor FROM audit_log a LEFT JOIN users u ON u.id = a.actor_user_id
                                   WHERE a.tenant_id = ? AND a.resource = 'contract' AND a.record_id = ? ORDER BY a.id DESC LIMIT 30", [$tid, $x['id']])]);
    }

    public function edit(Ctx $c, ?array $override = null, ?string $error = null): Response
    {
        $x = $c->authz()->find('contract', $c->id(), 'update');
        $row = ($override ?? []) + ['value' => cents_input($x['value_cents'])] + $x;
        return $c->render('sales/contracts/form', $this->vars($c, 'Vertrag bearbeiten', $row, $error));
    }

    public function update(Ctx $c): Response
    {
        $x = $c->authz()->find('contract', $c->id(), 'update');
        return Support::form($c, function () use ($c, $x) {
            $d = $this->input($c) + Support::ownership($c, 'contract', $x);
            if (!Support::updateVersioned($c, 'contracts', $x, $d)) {
                return $this->edit($c, $c->req->post, 'Der Vertrag wurde zwischenzeitlich geändert.');
            }
            // Vertragshistorie: geänderte Felder mit altem und neuem Wert
            $changes = [];
            foreach ($d as $k => $v) {
                if (array_key_exists($k, $x) && (string)$x[$k] !== (string)$v) {
                    $changes[$k] = [$x[$k], $v];
                }
            }
            if ($changes) {
                Support::audit($c, 'contract.updated', 'contract', (int)$x['id'], $changes);
                Support::history($c, ['company_id' => $x['company_id'], 'contact_id' => $x['contact_id']],
                    "Vertrag {$x['number']} geändert: " . implode(', ', array_keys($changes)));
            }
            $c->flash('success', 'Vertrag gespeichert.');
            return $c->redirect($c->t('/contracts/' . $x['id']));
        }, fn($err) => $this->edit($c, $c->req->post, $err));
    }

    public function cancel(Ctx $c): Response
    {
        $x = $c->authz()->find('contract', $c->id(), 'update');
        try {
            $end = Contracts::cancel($c->db(), $c->tenantId(), $x, $c->userId(), $c->req->input('cancel_reason'), $c->req->input('immediate') === '1');
        } catch (HttpException $e) {
            if ($e->status !== 422) {
                throw $e;
            }
            return $this->show($c, $e->getMessage());
        }
        Support::audit($c, 'contract.cancelled', 'contract', (int)$x['id']);
        $late = $end !== null && $x['end_date'] && $end !== $x['end_date'] && $c->req->input('immediate') !== '1';
        $c->flash('success', 'Kündigung erfasst' . ($end ? ', Vertragsende ' . fmt_date($end) : '') . ($late ? ' (Kündigungsfrist zum ' . fmt_date($x['end_date']) . ' war verstrichen)' : '') . '.');
        return $c->redirect($c->t('/contracts/' . $x['id']));
    }

    private function vars(Ctx $c, string $title, array $row, ?string $error): array
    {
        [$ow, $op] = $c->authz()->scopeSql('company', 'read', 'x');
        [$pw, $pp] = $c->authz()->scopeSql('product', 'read', 'x');
        return ['title' => $title, 'row' => $row, 'error' => $error, 'members' => Support::members($c), 'teams' => Support::teams($c),
            'canAssign' => empty($row['id']) ? $c->authz()->scope('contract', 'assign') > 0 : $c->authz()->can('contract', 'assign', $row),
            'companies' => array_column($c->db()->all("SELECT x.id, x.name FROM companies x WHERE $ow ORDER BY x.name LIMIT 1000", $op), 'name', 'id'),
            'products' => array_column($c->db()->all("SELECT x.id, x.name FROM products x WHERE $pw AND x.is_active = 1 ORDER BY x.name", $pp), 'name', 'id')];
    }

    private function input(Ctx $c): array
    {
        Support::required($c->req->input('title'), 'Titel');
        $value = parse_money($c->req->input('value'));
        if ($value === null || $value < 0) {
            throw new HttpException(422, 'Ungültiger Betrag.');
        }
        $start = Support::optionalDate($c->req->input('start_date'), 'Beginn') ?? throw new HttpException(422, 'Bitte den Vertragsbeginn angeben.');
        $end = Support::optionalDate($c->req->input('end_date'), 'Ende');
        if ($end && $end < $start) {
            throw new HttpException(422, 'Das Ende liegt vor dem Beginn.');
        }
        $interval = $c->req->input('billing_interval');
        return ['title' => mb_substr($c->req->input('title'), 0, 190), 'company_id' => Support::ref($c, 'company', $c->req->input('company_id')),
            'product_id' => Support::ref($c, 'product', $c->req->input('product_id')), 'start_date' => $start, 'end_date' => $end,
            'auto_renew' => (int)!empty($c->req->post['auto_renew']), 'renewal_term_months' => max(1, min(120, (int)$c->req->input('renewal_term_months', '12'))),
            'notice_period_days' => max(0, min(730, (int)$c->req->input('notice_period_days', '90'))),
            'billing_interval' => isset(Contracts::INTERVAL[$interval]) ? $interval : 'monthly', 'value_cents' => $value, 'currency' => 'EUR'];
    }
}
