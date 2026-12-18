<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Ctx;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Response;
use App\Crm\Support;

/** Zahlungsbedingungen pflegen (E-041), Recht tenant.admin. Zuordnung im Unternehmensstamm. */
final class PaymentTermController
{
    public function index(Ctx $c, ?string $error = null, array $posted = []): Response
    {
        $tid = $c->tenantId();
        $rows = $c->db()->all('SELECT p.*, (SELECT COUNT(*) FROM companies co WHERE co.tenant_id = p.tenant_id AND co.payment_term_id = p.id AND co.deleted_at IS NULL) AS used
                               FROM payment_terms p WHERE p.tenant_id = ? ORDER BY p.is_default DESC, p.name', [$tid]);
        return $c->render('admin/payment-terms', ['title' => 'Zahlungsbedingungen', 'rows' => $rows, 'error' => $error, 'posted' => $posted], $error ? 422 : 200);
    }

    public function store(Ctx $c): Response
    {
        return Support::form($c, function () use ($c) {
            $d = $this->input($c, null);
            $tid = $c->tenantId();
            $now = utc_now();
            $id = $c->db()->tx(function (Db $db) use ($c, $d, $tid, $now): int {
                $first = !$db->value('SELECT 1 FROM payment_terms WHERE tenant_id = ?', [$tid]);
                if ($first || $d['is_default']) {
                    $db->run('UPDATE payment_terms SET is_default = 0, version = version + 1, updated_at = ? WHERE tenant_id = ? AND is_default = 1', [$now, $tid]);
                    $d['is_default'] = 1;
                }
                return $db->insert('payment_terms', $d + ['tenant_id' => $tid, 'active' => 1, 'created_at' => $now, 'updated_at' => $now]);
            });
            Support::audit($c, 'payment_term.created', 'payment_term', $id);
            $c->flash('success', 'Zahlungsbedingung angelegt.');
            return $c->redirect($c->t('/settings/payment-terms'));
        }, fn($err) => $this->index($c, $err, $c->req->post));
    }

    public function update(Ctx $c): Response
    {
        $row = $this->find($c);
        return Support::form($c, function () use ($c, $row) {
            $d = $this->input($c, (int)$row['id']);
            $d['active'] = $c->req->input('active') === '1' || $d['is_default'] ? 1 : 0;
            $tid = $c->tenantId();
            $now = utc_now();
            $c->db()->tx(function (Db $db) use ($c, $row, $d, $tid, $now): void {
                if ($d['is_default'] && !(int)$row['is_default']) {
                    $db->run('UPDATE payment_terms SET is_default = 0, version = version + 1, updated_at = ? WHERE tenant_id = ? AND is_default = 1', [$now, $tid]);
                }
                $d['is_default'] = $d['is_default'] || (int)$row['is_default'] ? 1 : 0;   // Standard wechselt nur durch eine andere Bedingung
                $n = $db->run('UPDATE payment_terms SET name = ?, text = ?, due_days = ?, is_default = ?, active = ?, version = version + 1, updated_at = ?
                               WHERE tenant_id = ? AND id = ? AND version = ?',
                    [$d['name'], $d['text'], $d['due_days'], $d['is_default'], $d['is_default'] ? 1 : $d['active'], $now, $tid, $row['id'], (int)$c->req->input('version')])->rowCount();
                if ($n !== 1) {
                    throw new HttpException(409, 'Die Zahlungsbedingung wurde zwischenzeitlich geändert. Bitte neu laden.');
                }
            });
            Support::audit($c, 'payment_term.updated', 'payment_term', (int)$row['id']);
            $c->flash('success', 'Zahlungsbedingung gespeichert.');
            return $c->redirect($c->t('/settings/payment-terms'));
        }, fn($err) => $this->index($c, $err));
    }

    /** Löschen: Unternehmen mit dieser Bedingung erhalten wieder den Standard. */
    public function delete(Ctx $c): Response
    {
        $row = $this->find($c);
        if ((int)$row['is_default']) {
            return $this->index($c, 'Die Standardbedingung lässt sich nicht löschen. Bitte zuerst eine andere Bedingung als Standard festlegen.');
        }
        $tid = $c->tenantId();
        $c->db()->tx(function (Db $db) use ($row, $tid): void {
            $db->run('UPDATE companies SET payment_term_id = NULL WHERE tenant_id = ? AND payment_term_id = ?', [$tid, $row['id']]);
            $db->run('DELETE FROM payment_terms WHERE tenant_id = ? AND id = ?', [$tid, $row['id']]);
        });
        Support::audit($c, 'payment_term.deleted', 'payment_term', (int)$row['id'], ['name' => $row['name']]);
        $c->flash('success', 'Zahlungsbedingung gelöscht.');
        return $c->redirect($c->t('/settings/payment-terms'));
    }

    private function input(Ctx $c, ?int $id): array
    {
        $name = trim($c->req->input('name'));
        $text = trim(str_replace("\r", '', $c->req->input('text')));
        Support::required($name, 'Bezeichnung');
        Support::required($text, 'Text');
        $days = $c->req->input('due_days');
        if (!preg_match('/^\d{1,3}$/', $days) || (int)$days > 365) {
            throw new HttpException(422, 'Zahlungsziel: bitte 0 bis 365 Tage angeben.');
        }
        if (mb_strlen($name) > 120 || mb_strlen($text) > 500) {
            throw new HttpException(422, 'Bezeichnung höchstens 120, Text höchstens 500 Zeichen.');
        }
        if ($c->db()->value('SELECT 1 FROM payment_terms WHERE tenant_id = ? AND name = ? AND id <> ?', [$c->tenantId(), $name, $id ?? 0])) {
            throw new HttpException(422, 'Es gibt schon eine Zahlungsbedingung mit dieser Bezeichnung.');
        }
        return ['name' => $name, 'text' => $text, 'due_days' => (int)$days, 'is_default' => $c->req->input('is_default') === '1' ? 1 : 0];
    }

    private function find(Ctx $c): array
    {
        return $c->db()->one('SELECT * FROM payment_terms WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $c->id()])
            ?? throw new HttpException(404, 'Zahlungsbedingung nicht gefunden.');
    }
}
