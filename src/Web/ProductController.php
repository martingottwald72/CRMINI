<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;
use App\Crm\Support;

/** Produkte und Leistungen (Preisliste) für Angebote und Verträge. */
final class ProductController
{
    public const RECURRING = ['none' => 'einmalig', 'monthly' => 'monatlich', 'yearly' => 'jährlich'];

    public function index(Ctx $c): Response
    {
        [$w, $p] = $c->authz()->scopeSql('product', 'read', 'x');
        $rows = $c->db()->all("SELECT x.*, (SELECT COUNT(*) FROM contracts ct WHERE ct.tenant_id = x.tenant_id AND ct.product_id = x.id AND ct.status = 'active' AND ct.deleted_at IS NULL) AS active_contracts
            FROM products x WHERE $w ORDER BY x.is_active DESC, x.name LIMIT 500", $p);
        return $c->render('sales/products/index', ['title' => 'Produkte & Leistungen', 'rows' => $rows]);
    }

    public function create(Ctx $c, array $row = [], ?string $error = null): Response
    {
        return $c->render('sales/products/form', ['title' => 'Neues Produkt', 'row' => $row + ['unit' => 'Stück', 'tax_rate' => 19, 'recurring' => 'none', 'is_active' => 1], 'error' => $error]);
    }

    public function edit(Ctx $c, ?array $override = null, ?string $error = null): Response
    {
        $row = $c->authz()->find('product', $c->id(), 'update');
        $row = ($override ?? []) + ['price' => cents_input($row['price_cents'])] + $row;
        return $c->render('sales/products/form', ['title' => 'Produkt bearbeiten', 'row' => $row, 'error' => $error]);
    }

    public function store(Ctx $c): Response
    {
        return Support::form($c, function () use ($c) {
            $now = utc_now();
            $c->db()->insert('products', $this->input($c) + Support::ownership($c, 'product') + ['tenant_id' => $c->tenantId(), 'created_at' => $now, 'updated_at' => $now]);
            $c->flash('success', 'Produkt gespeichert.');
            return $c->redirect($c->t('/products'));
        }, fn($err) => $this->create($c, $c->req->post, $err));
    }

    public function update(Ctx $c): Response
    {
        $row = $c->authz()->find('product', $c->id(), 'update');
        return Support::form($c, function () use ($c, $row) {
            if (!Support::updateVersioned($c, 'products', $row, $this->input($c))) {
                return $this->edit($c, $c->req->post, 'Das Produkt wurde zwischenzeitlich geändert.');
            }
            $c->flash('success', 'Produkt gespeichert.');
            return $c->redirect($c->t('/products'));
        }, fn($err) => $this->edit($c, $c->req->post, $err));
    }

    private function input(Ctx $c): array
    {
        Support::required($c->req->input('name'), 'Name');
        $price = parse_money($c->req->input('price'));
        if ($price === null || $price < 0) {
            throw new HttpException(422, 'Ungültiger Preis.');
        }
        $rec = $c->req->input('recurring');
        $tax = (int)$c->req->input('tax_rate', '19');
        if (!in_array($tax, [0, 7, 19], true)) {
            throw new HttpException(422, 'Umsatzsteuer: 0, 7 oder 19 %.');
        }
        return ['name' => mb_substr($c->req->input('name'), 0, 190), 'sku' => Support::str($c, 'sku', 60), 'description' => Support::str($c, 'description', 5000),
            'unit' => Support::str($c, 'unit', 20) ?? 'Stück', 'price_cents' => $price, 'currency' => 'EUR', 'tax_rate' => $tax,
            'recurring' => isset(self::RECURRING[$rec]) ? $rec : 'none', 'is_active' => (int)!empty($c->req->post['is_active'])];
    }
}
