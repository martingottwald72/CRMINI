<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Ctx;
use App\Core\Response;

final class CompanyController
{
    public function index(Ctx $c): Response
    {
        [$w, $p] = $c->authz()->scopeSql('company', 'read', 'x');
        $q = $c->req->q('q');
        if ($q !== '') {
            $w .= " AND (x.name LIKE ? ESCAPE '!' OR x.city LIKE ? ESCAPE '!')";
            array_push($p, Support::like($q), Support::like($q));
        }
        $sort = in_array($c->req->q('sort'), ['name', 'city', 'updated_at'], true) ? $c->req->q('sort') : 'name';
        $dir = $sort === 'updated_at' ? 'DESC' : 'ASC';
        $rows = $c->db()->all(
            "SELECT x.*, u.name AS owner_name,
               (SELECT COUNT(*) FROM contacts k WHERE k.tenant_id = x.tenant_id AND k.company_id = x.id AND k.deleted_at IS NULL) AS contact_count
             FROM companies x LEFT JOIN users u ON u.id = x.owner_user_id WHERE $w ORDER BY x.$sort $dir LIMIT 500", $p
        );
        return $c->render('crm/companies/index', ['title' => 'Unternehmen', 'rows' => $rows, 'q' => $q, 'sort' => $sort]);
    }

    public function create(Ctx $c, array $row = [], ?string $error = null): Response
    {
        return $c->render('crm/companies/form', ['title' => 'Unternehmen anlegen', 'row' => $row, 'error' => $error,
            'members' => Support::members($c), 'teams' => Support::teams($c), 'canAssign' => $c->authz()->scope('company', 'assign') > 0, 'parents' => $this->parents($c, 0)],
            $error ? 422 : 200);
    }

    public function store(Ctx $c): Response
    {
        return Support::form($c, function () use ($c) {
            $data = $this->input($c) + Support::ownership($c, 'company');
            $now = utc_now();
            $id = $c->db()->insert('companies', $data + ['tenant_id' => $c->tenantId(), 'created_at' => $now, 'updated_at' => $now]);
            Support::audit($c, 'company.created', 'company', $id);
            \App\Workflow\Events::emit($c->db(), $c->tenantId(), $c->userId(), 'company.created', 'company', $id);
            $c->flash('success', 'Unternehmen angelegt.');
            return $c->redirect($c->t("/companies/$id"));
        }, fn($err) => $this->create($c, $c->req->post, $err));
    }

    public function show(Ctx $c): Response
    {
        $row = $c->authz()->find('company', $c->id());
        $db = $c->db();
        [$wc, $pc] = $c->authz()->scopeSql('contact', 'read', 'x');
        [$wo, $po] = $c->authz()->scopeSql('opportunity', 'read', 'x');
        return $c->render('crm/companies/show', [
            'title' => $row['name'], 'row' => $row,
            'owner' => $row['owner_user_id'] ? $db->value('SELECT name FROM users WHERE id = ?', [$row['owner_user_id']]) : null,
            'contacts' => $db->all("SELECT x.* FROM contacts x WHERE $wc AND x.company_id = ? ORDER BY x.last_name", [...$pc, $row['id']]),
            'opps' => $db->all("SELECT x.*, s.name AS stage_name, s.kind FROM opportunities x JOIN pipeline_stages s ON s.tenant_id = x.tenant_id AND s.id = x.stage_id WHERE $wo AND x.company_id = ? ORDER BY x.updated_at DESC", [...$po, $row['id']]),
            'timeline' => Support::timeline($c, 'company_id', (int)$row['id']),
            'refs' => ['company_id' => $row['id']], 'members' => Support::members($c),
            'canEdit' => $c->authz()->can('company', 'update', $row),
            'parent' => Support::visible($c, 'company', $row['parent_company_id'] ?? null, 'x.id, x.name'),
            'business' => self::business($c, (int)$row['id']),
            'subsidiaries' => (function () use ($c, $db, $row) {
                [$w, $p] = $c->authz()->scopeSql('company', 'read', 'x');
                return $db->all("SELECT x.id, x.name FROM companies x WHERE $w AND x.parent_company_id = ? ORDER BY x.name", [...$p, $row['id']]);
            })(),
        ]);
    }

    /** Angebote, Aufträge, Projekte und Kundenwert des Unternehmens – jeweils nur im Sichtbereich der Person. */
    public static function business(Ctx $c, int $companyId): array
    {
        $db = $c->db();
        $out = [];
        foreach (['quote' => "SELECT x.id, x.number, x.title, x.status, v.amount_cents, v.currency FROM quotes x
                      LEFT JOIN quote_versions v ON v.tenant_id = x.tenant_id AND v.quote_id = x.id AND v.version_no = x.current_version
                      WHERE %s AND x.deleted_at IS NULL AND x.company_id = ? ORDER BY x.id DESC LIMIT 20",
                  'order' => "SELECT x.id, x.number, x.title, x.status, x.amount_cents, x.currency FROM orders x WHERE %s AND x.deleted_at IS NULL AND x.company_id = ? ORDER BY x.id DESC LIMIT 20",
                  'project' => "SELECT x.id, x.title, x.status, x.end_date FROM projects x WHERE %s AND x.deleted_at IS NULL AND x.company_id = ? ORDER BY x.id DESC LIMIT 20"] as $res => $sql) {
            [$w, $p] = $c->authz()->scopeSql($res, 'read', 'x');
            $out[$res] = $db->all(sprintf($sql, $w), [...$p, $companyId]);
        }
        [$ow, $op] = $c->authz()->scopeSql('opportunity', 'read', 'x');
        $won = (int)$db->value("SELECT COALESCE(SUM(x.amount_cents), 0) FROM opportunities x JOIN pipeline_stages s ON s.tenant_id = x.tenant_id AND s.id = x.stage_id AND s.kind = 'won'
                                WHERE $ow AND x.deleted_at IS NULL AND x.company_id = ?", [...$op, $companyId]);
        // Vertragsumsatz bisher: MRR × abgelaufene Monate (wie Bericht „Kunden“)
        [$xw, $xp] = $c->authz()->scopeSql('contract', 'read', 'x');
        $contract = 0;
        $mrr = 0;
        $today = new \DateTimeImmutable(gmdate('Y-m-d'));
        foreach ($db->all("SELECT x.* FROM contracts x WHERE $xw AND x.deleted_at IS NULL AND x.company_id = ? AND x.status <> 'draft' AND x.start_date IS NOT NULL", [...$xp, $companyId]) as $x) {
            $contract += \App\Sales\Contracts::revenueToDate($x, $today);
            $mrr += $x['status'] === 'active' ? \App\Sales\Contracts::mrr($x) : 0;
        }
        $out['value'] = ['won' => $won, 'contract' => $contract, 'clv' => $won + $contract, 'mrr' => $mrr];
        return $out;
    }

    public function edit(Ctx $c, ?array $override = null, ?string $error = null): Response
    {
        $row = $c->authz()->find('company', $c->id(), 'update');
        return $c->render('crm/companies/form', ['title' => 'Unternehmen bearbeiten', 'row' => ($override ?? []) + $row, 'error' => $error,
            'members' => Support::members($c), 'teams' => Support::teams($c), 'canAssign' => $c->authz()->can('company', 'assign', $row), 'parents' => $this->parents($c, (int)$row['id'])],
            $error ? 422 : 200);
    }

    public function update(Ctx $c): Response
    {
        $row = $c->authz()->find('company', $c->id(), 'update');
        return Support::form($c, function () use ($c, $row) {
            $data = $this->input($c) + Support::ownership($c, 'company', $row);
            if (!Support::updateVersioned($c, 'companies', $row, $data)) {
                return $this->edit($c, null, 'Der Datensatz wurde zwischenzeitlich von jemand anderem geändert. Bitte die aktuelle Fassung prüfen und erneut speichern.');
            }
            Support::audit($c, 'company.updated', 'company', (int)$row['id']);
            $c->flash('success', 'Änderungen gespeichert.');
            return $c->redirect($c->t('/companies/' . $row['id']));
        }, fn($err) => $this->edit($c, $c->req->post, $err));
    }

    private function input(Ctx $c): array
    {
        $name = $c->req->input('name');
        Support::required($name, 'Name');
        $web = Support::str($c, 'website');
        if ($web !== null && !preg_match('#^https?://#i', $web)) {
            $web = 'https://' . $web;
        }
        return ['name' => mb_substr($name, 0, 190), 'website' => $web, 'industry' => Support::str($c, 'industry'),
            'city' => Support::str($c, 'city'), 'notes' => Support::str($c, 'notes', 5000),
            'customer_status' => in_array($c->req->input('customer_status'), \App\Sync\Registry::ENUMS['company.customer_status'], true) ? $c->req->input('customer_status') : 'prospect',
            'employees' => $c->req->input('employees') === '' ? null : max(0, (int)$c->req->input('employees')),
            'parent_company_id' => $this->parentInput($c)] + $this->billingInput($c);
    }

    /** Rechnungsanschrift und E-Rechnung (E-039). Fehlen die Felder im Formular (z. B. Schnellanlage), bleiben sie unverändert. */
    private function billingInput(Ctx $c): array
    {
        if (!isset($c->req->post['street'])) {
            return [];
        }
        $country = strtoupper($c->req->input('country_code') ?: 'DE');
        if (!preg_match('/^[A-Z]{2}$/', $country)) {
            throw new \App\Core\HttpException(422, 'Land bitte als zweistelligen Code angeben, z. B. DE.');
        }
        $vat = strtoupper(str_replace(' ', '', $c->req->input('vat_id')));
        if ($vat !== '' && !preg_match('/^[A-Z]{2}[A-Z0-9]{2,13}$/', $vat)) {
            throw new \App\Core\HttpException(422, 'Die USt-IdNr. ist ungültig, z. B. DE123456789.');
        }
        $format = $c->req->input('einvoice_format');
        return ['street' => Support::str($c, 'street'), 'postal_code' => Support::str($c, 'postal_code', 20), 'country_code' => $country,
            'vat_id' => $vat ?: null, 'invoice_email' => Support::optionalEmail($c->req->input('invoice_email')),
            'einvoice_format' => isset(\App\Billing\Invoices::FORMATS[$format]) ? $format : null,
            'buyer_reference' => Support::str($c, 'buyer_reference', 100), 'payment_term_id' => $this->paymentTermInput($c)];
    }

    /** Zahlungsbedingung (E-041): nur Bedingungen des eigenen Mandanten; leer = Standard des Mandanten. */
    private function paymentTermInput(Ctx $c): ?int
    {
        $raw = $c->req->input('payment_term_id');
        if ($raw === '') {
            return null;
        }
        if (!ctype_digit($raw) || !$c->db()->value('SELECT 1 FROM payment_terms WHERE tenant_id = ? AND id = ?', [$c->tenantId(), (int)$raw])) {
            throw new \App\Core\HttpException(422, 'Bitte eine gültige Zahlungsbedingung wählen.');
        }
        return (int)$raw;
    }

    /** Mögliche Muttergesellschaften im Sichtbereich (ohne sich selbst und eigene Töchter). */
    private function parents(Ctx $c, int $self): array
    {
        [$w, $p] = $c->authz()->scopeSql('company', 'read', 'x');
        $children = $self ? $this->descendants($c, $self) : [];
        return array_values(array_filter($c->db()->all("SELECT x.id, x.name FROM companies x WHERE $w ORDER BY x.name LIMIT 1000", $p),
            fn($r) => (int)$r['id'] !== $self && !in_array((int)$r['id'], $children, true)));
    }

    private function descendants(Ctx $c, int $id): array
    {
        $out = [];
        $level = [$id];
        for ($i = 0; $i < 10 && $level; $i++) {
            $level = array_map('intval', array_column($c->db()->all('SELECT id FROM companies WHERE tenant_id = ? AND parent_company_id IN (' . \App\Core\Db::placeholders(count($level)) . ')', [$c->tenantId(), ...$level]), 'id'));
            $out = [...$out, ...$level];
        }
        return $out;
    }

    private function parentInput(Ctx $c): ?int
    {
        $pid = Support::ref($c, 'company', $c->req->input('parent_company_id'));
        $self = (int)($c->params['id'] ?? 0);
        if ($pid && $self && ($pid === $self || in_array($pid, $this->descendants($c, $self), true))) {
            throw new \App\Core\HttpException(422, 'Ein Unternehmen kann nicht unter sich selbst oder einer Tochter hängen.');
        }
        return $pid;
    }
}
