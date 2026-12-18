<?php
declare(strict_types=1);

namespace App\Billing;

use App\Core\Ctx;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Response;
use App\Crm\Support;
use App\Sales\QuoteItems;
use App\Support\Settings;

/** Rechnungen aus Aufträgen (E-039). Jede Route prüft Mandant und Sichtbereich über den Authorizer. */
final class InvoiceController
{
    public function index(Ctx $c): Response
    {
        [$w, $p] = $c->authz()->scopeSql('invoice', 'read', 'x');
        $status = $c->req->q('status');
        $filter = '';
        if ($status === 'open') {
            $filter = " AND x.status = 'issued' AND x.type_code = 380";
        } elseif ($status === 'overdue') {
            $filter = " AND x.status = 'issued' AND x.type_code = 380 AND x.due_date < ?";
            $p[] = gmdate('Y-m-d');
        } elseif (isset(Invoices::STATUS[$status])) {
            $filter = ' AND x.status = ?';
            $p[] = $status;
        }
        $rows = $c->db()->all(
            "SELECT x.id, x.number, x.type_code, x.title, x.status, x.format, x.issue_date, x.due_date, x.gross_cents, x.currency, x.created_at,
                    co.name AS company_name
             FROM invoices x LEFT JOIN companies co ON co.tenant_id = x.tenant_id AND co.id = x.company_id
             WHERE $w$filter ORDER BY CASE WHEN x.status = 'draft' THEN 0 ELSE 1 END, x.issue_date DESC, x.id DESC LIMIT 500", $p
        );
        [$w2, $p2] = $c->authz()->scopeSql('invoice', 'read', 'x');
        $open = $c->db()->one("SELECT COUNT(*) AS n, COALESCE(SUM(x.gross_cents), 0) AS s FROM invoices x WHERE $w2 AND x.status = 'issued' AND x.type_code = 380", $p2);
        return $c->render('billing/index', ['title' => 'Rechnungen', 'rows' => $rows, 'status' => $status, 'open' => $open]);
    }

    /** Entwurf aus Auftrag (POST, idempotent genug: ein offener Entwurf je Auftrag wird wiederverwendet). */
    public function fromOrder(Ctx $c): Response
    {
        $order = $c->authz()->find('order', $c->id());
        $draft = $c->db()->value("SELECT x.id FROM invoices x WHERE x.tenant_id = ? AND x.order_id = ? AND x.status = 'draft' AND x.type_code = 380 AND x.deleted_at IS NULL",
            [$c->tenantId(), $order['id']]);
        if ($draft) {
            $c->flash('success', 'Es gibt bereits einen Rechnungsentwurf zu diesem Auftrag.');
            return $c->redirect($c->t("/invoices/$draft"));
        }
        $id = Invoices::draftFromOrder($c, $order);
        Support::history($c, ['company_id' => $order['company_id'], 'opportunity_id' => $order['opportunity_id']], "Rechnungsentwurf zu Auftrag {$order['number']} angelegt");
        $c->flash('success', 'Rechnungsentwurf angelegt. Bitte Positionen und Leistungszeitraum prüfen und dann festschreiben.');
        return $c->redirect($c->t("/invoices/$id"));
    }

    public function show(Ctx $c, ?array $override = null, ?string $error = null): Response
    {
        $inv = $c->authz()->find('invoice', $c->id());
        $db = $c->db();
        $tid = $c->tenantId();
        $company = Support::visible($c, 'company', $inv['company_id'], 'x.id, x.name, x.street, x.postal_code, x.city, x.country_code, x.vat_id, x.invoice_email, x.einvoice_format, x.buyer_reference');
        $order = Support::visible($c, 'order', $inv['order_id'], 'x.id, x.number, x.title, x.amount_cents, x.currency');
        $problems = [];
        if ($inv['status'] === 'draft') {
            $problems = Invoices::problems(Invoices::assemble($db, $tid, $inv, null, null, Invoices::recipient($c, $inv)), $inv['format']);
        }
        $related = $db->all('SELECT id, number, type_code, status FROM invoices WHERE tenant_id = ? AND deleted_at IS NULL AND (cancels_invoice_id = ? OR id = ?) AND id <> ?',
            [$tid, $inv['id'], (int)$inv['cancels_invoice_id'], $inv['id']]);
        $messages = $db->all('SELECT to_email, status, reason, sent_at, created_at FROM outbound_messages WHERE tenant_id = ? AND invoice_id = ? ORDER BY id DESC', [$tid, $inv['id']]);
        return $c->render('billing/show', [
            'title' => Invoices::label($inv) . ' ' . ($inv['number'] ?: '(Entwurf)'), 'inv' => ($override ?? []) + $inv,
            'items' => $override['items'] ?? Invoices::items($db, $tid, (int)$inv['id']), 'products' => $this->products($c),
            'company' => $company, 'order' => $order, 'problems' => $problems, 'related' => $related, 'messages' => $messages,
            'recipient' => Invoices::recipient($c, $inv), 'canEdit' => $c->authz()->can('invoice', 'update', $inv),
            'invoiced' => $order ? Invoices::invoicedNet($db, $tid, (int)$order['id']) : 0, 'error' => $error,
            'mailText' => Settings::get($db, $tid, 'inv_mail_text'),
        ], $error ? 422 : 200);
    }

    /** Entwurf speichern: Positionen, Leistungszeitraum, Bestellnummer, Zahlungsziel, Format, Hinweistext. */
    public function update(Ctx $c): Response
    {
        $inv = $c->authz()->find('invoice', $c->id(), 'update');
        if ($inv['status'] !== 'draft') {
            throw new HttpException(422, 'Festgeschriebene Rechnungen sind unveränderlich. Korrektur nur per Storno.');
        }
        return Support::form($c, function () use ($c, $inv) {
            $items = QuoteItems::parse($c->req->post, $this->productMap($c));
            $t = QuoteItems::totals($items);
            $format = $c->req->input('format');
            $data = [
                'format' => isset(Invoices::FORMATS[$format]) ? $format : $inv['format'],
                'title' => mb_substr(trim($c->req->input('title')) ?: $inv['title'], 0, 190),
                'period_start' => Support::optionalDate($c->req->input('period_start'), 'Leistungszeitraum von'),
                'period_end' => Support::optionalDate($c->req->input('period_end'), 'Leistungszeitraum bis'),
                'buyer_order_reference' => Support::str($c, 'buyer_order_reference', 100),
                'note' => Support::str($c, 'note', 2000),
                'due_days' => max(0, min(365, (int)$c->req->input('due_days', '14'))),
                'net_cents' => $t['net'], 'tax_cents' => array_sum($t['taxes']), 'gross_cents' => $t['gross'],
            ];
            if ($data['period_start'] && $data['period_end'] && $data['period_end'] < $data['period_start']) {
                throw new HttpException(422, 'Der Leistungszeitraum endet vor seinem Beginn.');
            }
            $ok = $c->db()->tx(function (Db $db) use ($c, $inv, $data, $items): bool {
                if (!Support::updateVersioned($c, 'invoices', $inv, $data)) {
                    return false;
                }
                Invoices::saveItems($db, $c->tenantId(), (int)$inv['id'], $items);
                return true;
            });
            if (!$ok) {
                return $this->show($c, $c->req->post, 'Der Entwurf wurde zwischenzeitlich geändert. Bitte die aktuelle Fassung prüfen und erneut speichern.');
            }
            Support::audit($c, 'invoice.updated', 'invoice', (int)$inv['id']);
            $c->flash('success', 'Entwurf gespeichert.');
            return $c->redirect($c->t('/invoices/' . $inv['id']));
        }, fn($err) => $this->show($c, $c->req->post + ['items' => $this->postedItems($c)], $err));
    }

    public function issue(Ctx $c): Response
    {
        $inv = $c->authz()->find('invoice', $c->id(), 'update');
        return Support::form($c, function () use ($c, $inv) {
            $r = Invoices::issue($c, $inv, (int)$c->req->input('version'));
            if ($inv['order_id']) {
                $o = $c->db()->one('SELECT company_id, opportunity_id FROM orders WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $inv['order_id']]);
                Support::history($c, ['company_id' => $o['company_id'], 'opportunity_id' => $o['opportunity_id']], "Rechnung {$r['number']} festgeschrieben (" . fmt_money($r['data']['totals']['gross'], $inv['currency']) . ')');
            }
            $c->flash('success', "Rechnung {$r['number']} festgeschrieben. Sie kann jetzt versendet werden.");
            return $c->redirect($c->t('/invoices/' . $inv['id']));
        }, fn($err) => $this->show($c, null, $err));
    }

    /** Entwurf verwerfen (hat noch keine Nummer, daher keine Lücke im Nummernkreis). */
    public function discard(Ctx $c): Response
    {
        $inv = $c->authz()->find('invoice', $c->id(), 'update');
        if ($inv['status'] !== 'draft') {
            throw new HttpException(422, 'Festgeschriebene Rechnungen können nicht gelöscht werden (Aufbewahrungspflicht). Bitte stornieren.');
        }
        $c->db()->tx(function (Db $db) use ($c, $inv): void {
            $db->run('DELETE FROM invoice_items WHERE tenant_id = ? AND invoice_id = ?', [$c->tenantId(), $inv['id']]);
            $db->run("DELETE FROM invoices WHERE tenant_id = ? AND id = ? AND status = 'draft'", [$c->tenantId(), $inv['id']]);
        });
        Support::audit($c, 'invoice.discarded', 'invoice', (int)$inv['id']);
        $c->flash('success', 'Rechnungsentwurf verworfen.');
        return $c->redirect($inv['order_id'] ? $c->t('/orders/' . $inv['order_id']) : $c->t('/invoices'));
    }

    /** Versand an die Rechnungsadresse des Kunden (sonst Kontaktperson) mit PDF bzw. XML im Anhang. */
    public function send(Ctx $c): Response
    {
        $inv = $c->authz()->find('invoice', $c->id(), 'update');
        if ($inv['status'] === 'draft') {
            throw new HttpException(422, 'Bitte die Rechnung zuerst festschreiben.');
        }
        $to = Support::optionalEmail($c->req->input('to_email')) ?? throw new HttpException(422, 'Bitte eine Empfängeradresse angeben.');
        $tid = $c->tenantId();
        $db = $c->db();
        $label = Invoices::label($inv);
        $sender = Settings::get($db, $tid, 'sender_name') ?: (string)$c->tenant['name'];
        $note = trim($c->req->input('message'));
        $attach = $inv['format'] === 'xrechnung' ? 'Die Rechnung liegt als XRechnung (XML) bei.' : 'Die Rechnung liegt als PDF mit eingebetteten Rechnungsdaten (ZUGFeRD) bei.';
        $body = "Guten Tag,\n\n" . ($note !== '' ? $note . "\n\n" : '')
            . "anbei erhalten Sie unsere $label {$inv['number']} über " . fmt_money((int)$inv['gross_cents'], $inv['currency'])
            . ((int)$inv['type_code'] === 380 && $inv['due_date'] ? ', zahlbar bis ' . fmt_date($inv['due_date']) : '') . ".\n$attach\n\nMit freundlichen Grüßen\n$sender";
        $id = null;
        $status = \App\Marketing\Messages::queue($db, $tid, ['to_email' => $to, 'subject' => "$label {$inv['number']}: {$inv['title']}", 'body' => $body,
            'invoice_id' => (int)$inv['id']], false, [], $id);
        if ($id !== null && str_starts_with($status, 'in Warteschlange')) {
            \App\Marketing\Messages::dispatch($db, $c->app->mailer, (string)$c->app->cfg['url'], 1, $id);
        }
        $state = (string)$db->value('SELECT status FROM outbound_messages WHERE tenant_id = ? AND id = ?', [$tid, $id]);
        if (in_array($state, ['sent', 'queued', 'sending'], true)) {
            $db->run('UPDATE invoices SET sent_at = ?, sent_to = ? WHERE tenant_id = ? AND id = ?', [utc_now(), $to, $tid, $inv['id']]);
        }
        if ($inv['order_id']) {
            $o = $db->one('SELECT company_id, opportunity_id FROM orders WHERE tenant_id = ? AND id = ?', [$tid, $inv['order_id']]);
            Support::history($c, ['company_id' => $o['company_id'], 'opportunity_id' => $o['opportunity_id']], "$label {$inv['number']} an $to versendet");
        }
        Support::audit($c, 'invoice.sent', 'invoice', (int)$inv['id'], ['to' => $to, 'status' => $state]);
        $msg = match ($state) {
            'sent' => "$label an $to versendet.",
            'queued', 'sending' => "$label an $to in die Warteschlange gestellt.",
            default => 'Nicht versendet: ' . ((string)$db->value('SELECT reason FROM outbound_messages WHERE tenant_id = ? AND id = ?', [$tid, $id]) ?: 'unbekannter Fehler') . '.',
        };
        $c->flash(in_array($state, ['sent', 'queued', 'sending'], true) ? 'success' : 'error', $msg);
        return $c->redirect($c->t('/invoices/' . $inv['id']));
    }

    public function paid(Ctx $c): Response
    {
        $inv = $c->authz()->find('invoice', $c->id(), 'update');
        $undo = $c->req->input('undo') === '1';
        $date = $undo ? null : (Support::optionalDate($c->req->input('paid_at'), 'Zahlungseingang') ?? (new \DateTimeImmutable('now', new \DateTimeZone($c->tz())))->format('Y-m-d'));
        [$from, $to] = $undo ? ['paid', 'issued'] : ['issued', 'paid'];
        if ((int)$inv['type_code'] !== 380 || $inv['status'] !== $from) {
            throw new HttpException(422, $undo ? 'Die Rechnung ist nicht als bezahlt markiert.' : 'Nur offene Rechnungen können als bezahlt markiert werden.');
        }
        $n = $c->db()->run('UPDATE invoices SET status = ?, paid_at = ?, version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ? AND status = ? AND version = ?',
            [$to, $date, utc_now(), $c->tenantId(), $inv['id'], $from, (int)$c->req->input('version')])->rowCount();
        if ($n !== 1) {
            throw new HttpException(409, 'Die Rechnung wurde zwischenzeitlich geändert. Bitte neu laden.');
        }
        Support::audit($c, $undo ? 'invoice.unpaid' : 'invoice.paid', 'invoice', (int)$inv['id'], ['paid_at' => $date]);
        $c->flash('success', $undo ? 'Zahlungseingang zurückgenommen.' : 'Zahlungseingang am ' . fmt_date($date) . ' erfasst.');
        return $c->redirect($c->t('/invoices/' . $inv['id']));
    }

    public function cancel(Ctx $c): Response
    {
        $inv = $c->authz()->find('invoice', $c->id(), 'update');
        if ((int)$c->req->input('version') !== (int)$inv['version']) {
            throw new HttpException(409, 'Die Rechnung wurde zwischenzeitlich geändert. Bitte neu laden.');
        }
        return Support::form($c, function () use ($c, $inv) {
            $creditId = Invoices::cancel($c, $inv, mb_substr(trim($c->req->input('reason')), 0, 500));
            $num = $c->db()->value('SELECT number FROM invoices WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $creditId]);
            $c->flash('success', "Rechnung {$inv['number']} storniert. Rechnungskorrektur $num erstellt – bitte dem Kunden zusenden.");
            return $c->redirect($c->t("/invoices/$creditId"));
        }, fn($err) => $this->show($c, null, $err));
    }

    /** PDF: festgeschrieben unverändert aus dem Archiv (Prüfsumme geprüft), Entwurf als Vorschau. */
    public function pdf(Ctx $c): Response
    {
        $inv = $c->authz()->find('invoice', $c->id());
        if ($inv['status'] === 'draft') {
            $db = $c->db();
            $data = Invoices::assemble($db, $c->tenantId(), $inv, 'ENTWURF', null, Invoices::recipient($c, $inv));
            $pdf = InvoicePdf::render($data, null, \App\Support\Logo::bytes($c->app->cfg, $db, $c->tenantId()));
            return $this->file($pdf, 'application/pdf', 'Rechnungsentwurf.pdf', true);
        }
        $pdf = (string)base64_decode((string)$inv['pdf_doc'], true);
        if (hash('sha256', $pdf) !== $inv['pdf_sha256']) {
            throw new HttpException(500, 'Die Prüfsumme der archivierten Rechnung stimmt nicht.');
        }
        return $this->file($pdf, 'application/pdf', Invoices::fileBase($inv) . '.pdf', $c->req->q('download') !== '1');
    }

    public function xml(Ctx $c): Response
    {
        $inv = $c->authz()->find('invoice', $c->id());
        if ($inv['status'] === 'draft') {
            throw new HttpException(404, 'Die XML-Datei entsteht beim Festschreiben.');
        }
        $xml = (string)$inv['xml_doc'];
        if (hash('sha256', $xml) !== $inv['xml_sha256']) {
            throw new HttpException(500, 'Die Prüfsumme der archivierten Rechnung stimmt nicht.');
        }
        return $this->file($xml, 'application/xml', Invoices::fileBase($inv) . '.xml', false);
    }

    private function file(string $data, string $mime, string $name, bool $inline): Response
    {
        return new Response($data, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => ($inline ? 'inline' : 'attachment') . '; filename="' . $name . '"',
            'Content-Length' => (string)strlen($data),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function products(Ctx $c): array
    {
        if (!$c->authz()->scope('product', 'read')) {
            return [];
        }
        [$w, $p] = $c->authz()->scopeSql('product', 'read', 'x');
        return $c->db()->all("SELECT x.id, x.name, x.price_cents, x.tax_rate, x.unit FROM products x WHERE $w AND x.is_active = 1 ORDER BY x.name LIMIT 300", $p);
    }

    private function productMap(Ctx $c): array
    {
        $out = [];
        foreach ($this->products($c) as $p) {
            $out[(int)$p['id']] = $p;
        }
        return $out;
    }

    /** Eingaben nach Validierungsfehler wieder anzeigen. */
    private function postedItems(Ctx $c): array
    {
        $out = [];
        $post = $c->req->post;
        foreach ((array)($post['item_desc'] ?? []) as $i => $desc) {
            $out[] = ['description' => (string)$desc, 'product_id' => (int)($post['item_product'][$i] ?? 0) ?: null, 'qty' => (string)($post['item_qty'][$i] ?? ''),
                'price' => (string)($post['item_price'][$i] ?? ''), 'discount_pct' => (int)($post['item_discount'][$i] ?? 0),
                'tax_rate' => (string)($post['item_tax'][$i] ?? ''), 'unit' => (string)($post['item_unit'][$i] ?? '')];
        }
        return $out;
    }
}
