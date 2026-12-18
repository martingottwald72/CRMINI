<?php
declare(strict_types=1);

namespace App\Billing;

use App\Core\Ctx;
use App\Core\Db;
use App\Core\HttpException;
use App\Crm\Support;
use App\Sales\QuoteItems;
use App\Support\Settings;

/**
 * Rechnungen (E-039): Entwurf aus Auftrag → Festschreiben (Nummer, Schnappschuss, XML/PDF mit SHA-256) → Versand → bezahlt.
 * Festgeschriebene Rechnungen ändern sich nie mehr; Korrektur nur per Storno (Rechnungskorrektur, Typ 381).
 */
final class Invoices
{
    public const FORMATS = ['zugferd' => 'ZUGFeRD (PDF mit eingebetteten Rechnungsdaten)', 'xrechnung' => 'XRechnung (XML, z. B. für öffentliche Auftraggeber)'];
    public const STATUS = ['draft' => 'Entwurf', 'issued' => 'Offen', 'paid' => 'Bezahlt', 'cancelled' => 'Storniert'];

    public static function label(array $inv): string
    {
        return (int)$inv['type_code'] === 381 ? 'Rechnungskorrektur' : 'Rechnung';
    }

    public static function statusLabel(array $inv): string
    {
        if ((int)$inv['type_code'] === 381 && $inv['status'] !== 'draft') {
            return 'Storno-Beleg';
        }
        if ($inv['status'] === 'issued' && $inv['due_date'] && $inv['due_date'] < gmdate('Y-m-d')) {
            return 'Überfällig';
        }
        return self::STATUS[$inv['status']] ?? $inv['status'];
    }

    /** Format des Kunden, sonst Mandantenstandard. */
    public static function formatFor(Db $db, int $tid, ?array $company): string
    {
        $f = (string)($company['einvoice_format'] ?? '');
        if (!isset(self::FORMATS[$f])) {
            $f = Settings::get($db, $tid, 'inv_format');
        }
        return isset(self::FORMATS[$f]) ? $f : 'zugferd';
    }

    /** Rechnungsempfänger: Rechnungs-Mailadresse am Kunden, sonst E-Mail der Kontaktperson aus der Verkaufschance. */
    public static function recipient(Ctx $c, array $invoice): ?string
    {
        $co = $c->db()->one('SELECT invoice_email FROM companies WHERE tenant_id = ? AND id = ?', [$c->tenantId(), $invoice['company_id']]);
        if (!empty($co['invoice_email'])) {
            return $co['invoice_email'];
        }
        $contact = self::orderContact($c->db(), $c->tenantId(), $invoice['order_id'] ? (int)$invoice['order_id'] : null);
        return $contact['email'] ?? null;
    }

    private static function orderContact(Db $db, int $tid, ?int $orderId): ?array
    {
        if (!$orderId) {
            return null;
        }
        return $db->one('SELECT k.first_name, k.last_name, k.email FROM orders o JOIN opportunities op ON op.tenant_id = o.tenant_id AND op.id = o.opportunity_id
                         JOIN contacts k ON k.tenant_id = op.tenant_id AND k.id = op.contact_id AND k.deleted_at IS NULL WHERE o.tenant_id = ? AND o.id = ?', [$tid, $orderId]);
    }

    /** Bereits berechneter Nettobetrag eines Auftrags (festgeschriebene, nicht stornierte Rechnungen). */
    public static function invoicedNet(Db $db, int $tid, int $orderId): int
    {
        return (int)$db->value("SELECT COALESCE(SUM(net_cents), 0) FROM invoices WHERE tenant_id = ? AND order_id = ? AND type_code = 380
                                AND status IN ('issued', 'paid') AND deleted_at IS NULL", [$tid, $orderId]);
    }

    /**
     * Entwurf aus einem Auftrag. Erste Rechnung: Positionen des angenommenen Angebots (oder Auftragswert als eine Position);
     * weitere Rechnungen (Teil-/Schlussrechnung): eine Position über den noch offenen Betrag.
     */
    public static function draftFromOrder(Ctx $c, array $order): int
    {
        $db = $c->db();
        $tid = $c->tenantId();
        if (!$order['company_id']) {
            throw new HttpException(422, 'Der Auftrag ist keinem Unternehmen zugeordnet. Bitte zuerst in der Verkaufschance ein Unternehmen hinterlegen.');
        }
        if ($order['status'] === 'cancelled') {
            throw new HttpException(422, 'Für einen stornierten Auftrag kann keine Rechnung erstellt werden.');
        }
        $already = self::invoicedNet($db, $tid, (int)$order['id']);
        $items = [];
        if ($already === 0 && $order['quote_version_id']) {
            foreach (QuoteItems::forVersion($db, $tid, (int)$order['quote_version_id']) as $it) {
                $items[] = array_intersect_key($it, array_flip(['product_id', 'description', 'unit', 'quantity_milli', 'unit_price_cents', 'discount_pct', 'tax_rate', 'total_cents']));
            }
        }
        $open = (int)$order['amount_cents'] - $already;
        if (!$items && $open > 0) {
            $items[] = ['product_id' => null, 'description' => mb_substr(($already ? 'Restbetrag: ' : '') . $order['title'], 0, 255), 'unit' => 'pauschal',
                'quantity_milli' => 1000, 'unit_price_cents' => $open, 'discount_pct' => 0, 'tax_rate' => 19, 'total_cents' => $open];
        }
        $company = $db->one('SELECT * FROM companies WHERE tenant_id = ? AND id = ?', [$tid, $order['company_id']]);
        $now = utc_now();
        return $db->tx(function (Db $db) use ($c, $tid, $order, $items, $company, $now): int {
            $t = QuoteItems::totals($items);
            $id = $db->insert('invoices', [
                'tenant_id' => $tid, 'order_id' => (int)$order['id'], 'company_id' => (int)$order['company_id'],
                'type_code' => 380, 'status' => 'draft', 'format' => self::formatFor($db, $tid, $company),
                'title' => $order['title'], 'currency' => $order['currency'],
                'net_cents' => $t['net'], 'tax_cents' => array_sum($t['taxes']), 'gross_cents' => $t['gross'],
                // Zahlungsziel aus der Zahlungsbedingung des Kunden bzw. dem Standard (E-041), sonst aus „Rechnungen einrichten“
                'due_days' => max(0, min(365, (int)(\App\Sales\PaymentTerms::forCompany($db, $tid, (int)$order['company_id'])['due_days'] ?? Settings::get($db, $tid, 'inv_due_days')))),
                'owner_user_id' => $order['owner_user_id'], 'team_id' => $order['team_id'], 'created_at' => $now, 'updated_at' => $now,
            ]);
            self::saveItems($db, $tid, $id, $items);
            Support::audit($c, 'invoice.draft', 'invoice', $id, ['order_id' => (int)$order['id']]);
            return $id;
        });
    }

    /** Zahlungshinweis: Text der Zahlungsbedingung des Kunden (E-041) mit Fälligkeit, sonst Standardsatz. */
    private static function paymentText(Db $db, int $tid, int $companyId, ?string $dueDate, int $days): string
    {
        $term = \App\Sales\PaymentTerms::forCompany($db, $tid, $companyId);
        // {{tage}} folgt dem Zahlungsziel der Rechnung (kann je Rechnung abweichen)
        $text = $term ? trim(\App\Sales\PaymentTerms::text(['due_days' => $days] + $term, $dueDate)) : '';
        if ($text === '') {
            return 'Zahlbar bis ' . fmt_date($dueDate) . ' ohne Abzug.';
        }
        return str_contains((string)$term['text'], '{{faellig_am}}') || !$dueDate ? $text : $text . ' Fällig am ' . fmt_date($dueDate) . '.';
    }

    public static function saveItems(Db $db, int $tid, int $invoiceId, array $items): void
    {
        $db->run('DELETE FROM invoice_items WHERE tenant_id = ? AND invoice_id = ?', [$tid, $invoiceId]);
        $now = utc_now();
        foreach (array_values($items) as $i => $it) {
            $db->insert('invoice_items', [
                'tenant_id' => $tid, 'invoice_id' => $invoiceId, 'position' => $i + 1, 'product_id' => $it['product_id'] ?? null,
                'description' => $it['description'], 'unit' => $it['unit'] ?? null, 'quantity_milli' => (int)$it['quantity_milli'],
                'unit_price_cents' => (int)$it['unit_price_cents'], 'discount_pct' => (int)$it['discount_pct'], 'tax_rate' => (int)$it['tax_rate'],
                'total_cents' => (int)$it['total_cents'], 'created_at' => $now,
            ]);
        }
    }

    public static function items(Db $db, int $tid, int $invoiceId): array
    {
        return $db->all('SELECT * FROM invoice_items WHERE tenant_id = ? AND invoice_id = ? ORDER BY position', [$tid, $invoiceId]);
    }

    /** Rechnungssteller aus den Mandanteneinstellungen. */
    public static function seller(Db $db, int $tid): array
    {
        $g = fn(string $k) => trim(Settings::get($db, $tid, $k));
        $name = $g('inv_name') ?: (string)$db->value('SELECT name FROM tenants WHERE id = ?', [$tid]);
        return ['name' => $name, 'street' => $g('inv_street'), 'postcode' => $g('inv_postcode'), 'city' => $g('inv_city'),
            'country' => strtoupper($g('inv_country') ?: 'DE'), 'vat_id' => strtoupper(str_replace(' ', '', $g('inv_vat_id'))),
            'tax_number' => $g('inv_tax_number'), 'contact_name' => $g('inv_contact'), 'phone' => $g('inv_phone'), 'email' => $g('inv_email'),
            'iban' => strtoupper(str_replace(' ', '', $g('inv_iban'))), 'bic' => strtoupper(str_replace(' ', '', $g('inv_bic'))),
            'bank_name' => $g('inv_bank'), 'account_holder' => $name];
    }

    /**
     * Vollständige Rechnungsdaten (für XML, PDF und Schnappschuss). $number/$issueDate überschreiben die Entwurfswerte.
     */
    public static function assemble(Db $db, int $tid, array $invoice, ?string $number = null, ?string $issueDate = null, ?string $email = null): array
    {
        $items = self::items($db, $tid, (int)$invoice['id']);
        $company = $db->one('SELECT * FROM companies WHERE tenant_id = ? AND id = ?', [$tid, $invoice['company_id']]) ?? [];
        $order = $invoice['order_id'] ? $db->one('SELECT number FROM orders WHERE tenant_id = ? AND id = ?', [$tid, $invoice['order_id']]) : null;
        $contact = self::orderContact($db, $tid, $invoice['order_id'] ? (int)$invoice['order_id'] : null);
        $issueDate ??= $invoice['issue_date'] ?: gmdate('Y-m-d');
        $dueDate = (new \DateTimeImmutable($issueDate))->modify('+' . (int)$invoice['due_days'] . ' days')->format('Y-m-d');
        $seller = self::seller($db, $tid);
        $country = strtoupper((string)($company['country_code'] ?? '') ?: 'DE');
        $buyerVat = strtoupper(str_replace(' ', '', (string)($company['vat_id'] ?? '')));
        // 0 %: innergemeinschaftliche Leistung an Unternehmer mit USt-IdNr. im EU-Ausland → Reverse Charge, sonst steuerbefreit
        $reverse = $country !== 'DE' && $buyerVat !== '';
        $preceding = null;
        if ($invoice['cancels_invoice_id']) {
            $p = $db->one('SELECT number, issue_date FROM invoices WHERE tenant_id = ? AND id = ?', [$tid, $invoice['cancels_invoice_id']]);
            $preceding = ['number' => $p['number'], 'date' => $p['issue_date']];
        }
        $hasZero = (bool)array_filter($items, fn($it) => (int)$it['tax_rate'] === 0);
        $exempt = $reverse ? 'Steuerschuldnerschaft des Leistungsempfängers (Reverse Charge)' : trim(Settings::get($db, $tid, 'inv_exempt_reason'));
        $orderNo = $order['number'] ?? null;
        return [
            'number' => $number ?? ($invoice['number'] ?: 'ENTWURF'), 'type' => (int)$invoice['type_code'], 'issue_date' => $issueDate,
            'due_date' => $dueDate, 'currency' => $invoice['currency'],
            'period_start' => $invoice['period_start'], 'period_end' => $invoice['period_end'], 'delivery_date' => null,
            'order_reference' => $orderNo, 'buyer_order_reference' => $invoice['buyer_order_reference'],
            // BT-10 ist in der XRechnung Pflicht: Leitweg-ID/Käuferreferenz am Kunden, sonst Bestellnummer, sonst Auftragsnummer
            'buyer_reference' => trim((string)($company['buyer_reference'] ?? '')) ?: ($invoice['buyer_order_reference'] ?: $orderNo),
            'note' => $invoice['note'], 'payment_terms' => (int)$invoice['type_code'] === 381 ? '' : self::paymentText($db, $tid, (int)$invoice['company_id'], $dueDate, (int)$invoice['due_days']),
            'legal_note' => $hasZero ? $exempt : null, 'zero_category' => $reverse ? 'AE' : 'E', 'exempt_reason' => $hasZero ? $exempt : null,
            'preceding' => $preceding,
            'seller' => $seller,
            'buyer' => ['name' => (string)($company['name'] ?? ''), 'contact' => $contact ? trim($contact['first_name'] . ' ' . $contact['last_name']) : '',
                'street' => trim((string)($company['street'] ?? '')), 'postcode' => trim((string)($company['postal_code'] ?? '')),
                'city' => trim((string)($company['city'] ?? '')), 'country' => $country, 'vat_id' => $buyerVat, 'email' => $email ?? ''],
            'lines' => $items, 'totals' => QuoteItems::totals($items),
            'footer' => trim(Settings::get($db, $tid, 'inv_footer')),
        ];
    }

    /** Fehlende Pflichtangaben vor dem Festschreiben (leere Liste = bereit). @return list<string> */
    public static function problems(array $inv, string $format): array
    {
        $p = [];
        $s = $inv['seller'];
        $b = $inv['buyer'];
        foreach (['street' => 'Straße', 'postcode' => 'PLZ', 'city' => 'Ort'] as $k => $l) {
            if (($s[$k] ?? '') === '') {
                $p[] = "Rechnungssteller: $l fehlt (Einstellungen → Rechnungen).";
            }
        }
        if ($s['vat_id'] === '' && $s['tax_number'] === '') {
            $p[] = 'Rechnungssteller: USt-IdNr. oder Steuernummer fehlt (Einstellungen → Rechnungen).';
        }
        if ($s['iban'] === '' && (int)$inv['type'] === 380) {
            $p[] = 'Rechnungssteller: IBAN für die Zahlung fehlt (Einstellungen → Rechnungen).';
        } elseif ($s['iban'] !== '' && !self::validIban($s['iban'])) {
            $p[] = 'Rechnungssteller: Die IBAN ist ungültig (Prüfziffer).';
        }
        if ($format === 'xrechnung') {
            foreach (['contact_name' => 'Ansprechperson', 'phone' => 'Telefon', 'email' => 'E-Mail'] as $k => $l) {
                if (($s[$k] ?? '') === '') {
                    $p[] = "XRechnung: $l des Rechnungsstellers fehlt (Einstellungen → Rechnungen).";
                }
            }
            if (($b['email'] ?? '') === '') {
                $p[] = 'XRechnung: Rechnungs-E-Mail des Kunden fehlt (Unternehmen bearbeiten).';
            }
        }
        foreach (['name' => 'Name', 'street' => 'Straße', 'postcode' => 'PLZ', 'city' => 'Ort'] as $k => $l) {
            if (($b[$k] ?? '') === '') {
                $p[] = "Kunde: $l der Rechnungsanschrift fehlt (Unternehmen bearbeiten).";
            }
        }
        if (!$inv['lines']) {
            $p[] = 'Die Rechnung hat keine Positionen.';
        } elseif ($inv['totals']['gross'] <= 0) {
            $p[] = 'Der Rechnungsbetrag muss größer als 0 sein.';
        }
        if (!empty($inv['exempt_reason']) || array_filter($inv['lines'], fn($l) => (int)$l['tax_rate'] === 0)) {
            if (($inv['exempt_reason'] ?? '') === '') {
                $p[] = 'Positionen mit 0 % Umsatzsteuer brauchen einen Befreiungshinweis (Einstellungen → Rechnungen), z. B. „Steuerfrei nach § 4 Nr. 21 UStG“.';
            } elseif ($inv['zero_category'] === 'AE' && $s['vat_id'] === '') {
                $p[] = 'Reverse Charge braucht die USt-IdNr. des Rechnungsstellers.';
            }
        }
        if (($inv['period_start'] ?? null) xor ($inv['period_end'] ?? null)) {
            $p[] = 'Leistungszeitraum: bitte Beginn und Ende angeben (oder beides leer lassen).';
        }
        return $p;
    }

    public static function validIban(string $iban): bool
    {
        $iban = strtoupper(str_replace(' ', '', $iban));
        if (!preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{10,30}$/', $iban)) {
            return false;
        }
        $num = '';
        foreach (str_split(substr($iban, 4) . substr($iban, 0, 4)) as $ch) {
            $num .= ctype_alpha($ch) ? (string)(ord($ch) - 55) : $ch;
        }
        $mod = 0;
        foreach (str_split($num, 7) as $part) {
            $mod = (int)(($mod . $part)) % 97;
        }
        return $mod === 1;
    }

    /** Nächste Rechnungsnummer RE-JJJJ-NNN je Mandant (Rechnungen und Rechnungskorrekturen in einem Nummernkreis). */
    public static function nextNumber(Db $db, int $tid, string $year): string
    {
        $base = 'RE-' . $year . '-';
        $last = $db->value("SELECT number FROM invoices WHERE tenant_id = ? AND number LIKE ? ORDER BY LENGTH(number) DESC, number DESC LIMIT 1", [$tid, $base . '%']);
        $n = $last ? (int)substr((string)$last, strlen($base)) + 1 : 1;
        return $base . str_pad((string)$n, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Festschreiben: Nummer vergeben, Daten einfrieren, XML (CII) und PDF/A-3 erzeugen und mit Prüfsummen speichern.
     * Optimistische Sperre über version; danach ist die Rechnung unveränderlich.
     */
    public static function issue(Ctx $c, array $invoice, ?int $expectedVersion = null): array
    {
        $db = $c->db();
        $tid = $c->tenantId();
        if ($invoice['status'] !== 'draft') {
            throw new HttpException(422, 'Nur Entwürfe können festgeschrieben werden.');
        }
        $today = (new \DateTimeImmutable('now', new \DateTimeZone($c->tz())))->format('Y-m-d');
        $email = self::recipient($c, $invoice);
        $attempt = function () use ($c, $db, $tid, $invoice, $today, $email, $expectedVersion): array {
            return $db->tx(function (Db $db) use ($c, $tid, $invoice, $today, $email, $expectedVersion): array {
                $number = self::nextNumber($db, $tid, substr($today, 0, 4));
                $data = self::assemble($db, $tid, $invoice, $number, $today, $email);
                $format = $invoice['format'];
                if ($problems = self::problems($data, $format)) {
                    throw new HttpException(422, "Die Rechnung kann noch nicht festgeschrieben werden:\n– " . implode("\n– ", $problems));
                }
                $xml = Cii::build($data, $format === 'xrechnung' ? 'xrechnung' : 'zugferd');
                $logo = \App\Support\Logo::bytes($c->app->cfg, $db, $tid);
                $pdf = InvoicePdf::render($data, $format === 'zugferd' ? $xml : null, $logo);
                $now = utc_now();
                $n = $db->run("UPDATE invoices SET number = ?, status = 'issued', issue_date = ?, due_date = ?, snapshot = ?, xml_doc = ?, xml_sha256 = ?,
                               pdf_doc = ?, pdf_sha256 = ?, net_cents = ?, tax_cents = ?, gross_cents = ?, issued_at = ?, issued_by_user_id = ?,
                               version = version + 1, updated_at = ? WHERE tenant_id = ? AND id = ? AND status = 'draft' AND version = ?",
                    [$number, $today, (int)$invoice['type_code'] === 381 ? null : $data['due_date'], json_encode($data, JSON_UNESCAPED_UNICODE),
                     $xml, hash('sha256', $xml), base64_encode($pdf), hash('sha256', $pdf), $data['totals']['net'], array_sum($data['totals']['taxes']),
                     $data['totals']['gross'], $now, $c->userId(), $now, $tid, $invoice['id'], $expectedVersion ?? (int)$invoice['version']])->rowCount();
                if ($n !== 1) {
                    throw new HttpException(409, 'Die Rechnung wurde zwischenzeitlich geändert. Bitte neu laden und prüfen.');
                }
                Support::audit($c, 'invoice.issued', 'invoice', (int)$invoice['id'], ['number' => $number, 'gross_cents' => $data['totals']['gross'],
                    'xml_sha256' => hash('sha256', $xml), 'pdf_sha256' => hash('sha256', $pdf)]);
                return ['number' => $number, 'data' => $data];
            });
        };
        try {
            return $attempt();
        } catch (\PDOException $e) {
            if (!$db->isUniqueViolation($e)) {
                throw $e;
            }
            return $attempt();   // gleichzeitige Nummernvergabe: einmal mit der nächsten Nummer wiederholen
        }
    }

    /** Storno: Rechnungskorrektur (381) mit denselben Positionen, sofort festgeschrieben; Original wird „storniert“. */
    public static function cancel(Ctx $c, array $invoice, string $reason): int
    {
        $db = $c->db();
        $tid = $c->tenantId();
        if ((int)$invoice['type_code'] !== 380 || !in_array($invoice['status'], ['issued', 'paid'], true)) {
            throw new HttpException(422, 'Nur festgeschriebene Rechnungen können storniert werden.');
        }
        $id = $db->tx(function (Db $db) use ($c, $tid, $invoice, $reason): int {
            $now = utc_now();
            $n = $db->run("UPDATE invoices SET status = 'cancelled', cancelled_at = ?, version = version + 1, updated_at = ?
                           WHERE tenant_id = ? AND id = ? AND status IN ('issued', 'paid') AND version = ?",
                [$now, $now, $tid, $invoice['id'], (int)$invoice['version']])->rowCount();
            if ($n !== 1) {
                throw new HttpException(409, 'Die Rechnung wurde zwischenzeitlich geändert. Bitte neu laden.');
            }
            $creditId = $db->insert('invoices', [
                'tenant_id' => $tid, 'order_id' => $invoice['order_id'], 'company_id' => $invoice['company_id'], 'cancels_invoice_id' => (int)$invoice['id'],
                'type_code' => 381, 'status' => 'draft', 'format' => $invoice['format'], 'title' => mb_substr('Storno ' . $invoice['number'] . ': ' . $invoice['title'], 0, 190),
                'currency' => $invoice['currency'], 'due_days' => 0, 'period_start' => $invoice['period_start'], 'period_end' => $invoice['period_end'],
                'buyer_order_reference' => $invoice['buyer_order_reference'], 'note' => $reason !== '' ? 'Grund: ' . $reason : null,
                'owner_user_id' => $invoice['owner_user_id'], 'team_id' => $invoice['team_id'], 'created_at' => $now, 'updated_at' => $now,
            ]);
            self::saveItems($db, $tid, $creditId, self::items($db, $tid, (int)$invoice['id']));
            $credit = $db->one('SELECT * FROM invoices WHERE tenant_id = ? AND id = ?', [$tid, $creditId]);
            self::issue($c, $credit);
            Support::audit($c, 'invoice.cancelled', 'invoice', (int)$invoice['id'], ['credit_note_id' => $creditId, 'reason' => $reason]);
            return $creditId;
        });
        return $id;
    }

    /** Anhänge für den Versand: ZUGFeRD → PDF; XRechnung → XML (die XML ist die Rechnung). */
    public static function attachments(Db $db, int $tid, int $invoiceId): array
    {
        $inv = $db->one("SELECT number, type_code, format, xml_doc, pdf_doc, pdf_sha256, xml_sha256 FROM invoices WHERE tenant_id = ? AND id = ? AND status <> 'draft'", [$tid, $invoiceId]);
        if (!$inv) {
            return [];
        }
        $name = self::fileBase($inv);
        if ($inv['format'] === 'xrechnung') {
            $xml = (string)$inv['xml_doc'];
            if (hash('sha256', $xml) !== $inv['xml_sha256']) {
                throw new \RuntimeException('Prüfsumme der Rechnung stimmt nicht – Versand abgebrochen.');
            }
            return [['name' => "$name.xml", 'mime' => 'application/xml', 'data' => $xml]];
        }
        $pdf = (string)base64_decode((string)$inv['pdf_doc'], true);
        if (hash('sha256', $pdf) !== $inv['pdf_sha256']) {
            throw new \RuntimeException('Prüfsumme der Rechnung stimmt nicht – Versand abgebrochen.');
        }
        return [['name' => "$name.pdf", 'mime' => 'application/pdf', 'data' => $pdf]];
    }

    public static function fileBase(array $inv): string
    {
        return ((int)$inv['type_code'] === 381 ? 'Rechnungskorrektur_' : 'Rechnung_') . preg_replace('/[^A-Za-z0-9-]/', '_', (string)$inv['number']);
    }
}
