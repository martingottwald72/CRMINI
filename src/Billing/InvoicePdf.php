<?php
declare(strict_types=1);

namespace App\Billing;

use App\Sales\QuoteItems;

/**
 * Sichtbare Rechnung als PDF/A-3 (E-039). Inhalt nach § 14 Abs. 4 UStG: vollständige Namen und Anschriften,
 * Steuernummer oder USt-IdNr., Ausstellungsdatum, fortlaufende Nummer, Menge und Art der Leistung,
 * Leistungszeitpunkt/-zeitraum, Entgelt je Steuersatz, Steuersatz und Steuerbetrag, ggf. Hinweis auf Steuerbefreiung.
 * Bei ZUGFeRD wird die CII-XML als factur-x.xml eingebettet (Beziehung „Alternative“).
 */
final class InvoicePdf
{
    private const L = 56.0;
    private const R = 539.0;
    private const GREY = [90, 90, 90];
    private const BOTTOM = 760.0;

    public static function render(array $inv, ?string $xml, ?string $logo = null, ?int $time = null): string
    {
        $isCredit = (int)$inv['type'] === 381;
        $title = ($isCredit ? 'Rechnungskorrektur ' : 'Rechnung ') . $inv['number'];
        $pdf = new PdfA($title, $inv['seller']['name'], $time);
        $fonts = dirname(__DIR__, 2) . '/resources/fonts';
        $pdf->font('F1', "$fonts/DejaVuSans.ttf");
        $pdf->font('F2', "$fonts/DejaVuSans-Bold.ttf");
        $pdf->addPage();
        $s = $inv['seller'];
        $b = $inv['buyer'];
        $cur = $inv['currency'];
        $money = static fn(int $c) => fmt_money($c, $cur);

        // Kopf: Logo rechts, Absenderzeile über der Anschrift (DIN 5008), Anschrift, Rechnungsangaben rechts
        if ($logo !== null) {
            $pdf->image($logo, 380, 40, 159, 56);
        }
        $pdf->text(self::L, 120, implode(' · ', array_filter([$s['name'], $s['street'] ?? '', trim(($s['postcode'] ?? '') . ' ' . ($s['city'] ?? ''))])), 'F1', 7, 'L', self::GREY);
        $pdf->line(self::L, 124, 300, 124, 0.3, self::GREY);
        $y = 140;
        foreach (array_filter([$b['name'], $b['contact'] ?? '', $b['street'] ?? '', trim(($b['postcode'] ?? '') . ' ' . ($b['city'] ?? '')),
                     ($b['country'] ?? 'DE') !== 'DE' ? (string)$b['country'] : '']) as $line) {
            $pdf->text(self::L, $y, $line, 'F1', 10);
            $y += 13;
        }
        $meta = [
            [$isCredit ? 'Korrektur-Nr.' : 'Rechnungs-Nr.', $inv['number']],
            ['Rechnungsdatum', fmt_date($inv['issue_date'])],
        ];
        if (!empty($inv['preceding'])) {
            $meta[] = ['zu Rechnung', $inv['preceding']['number'] . ' vom ' . fmt_date($inv['preceding']['date'])];
        }
        if (!empty($inv['period_start']) && !empty($inv['period_end'])) {
            $meta[] = ['Leistungszeitraum', fmt_date($inv['period_start']) . ' – ' . fmt_date($inv['period_end'])];
        } elseif (!empty($inv['delivery_date'])) {
            $meta[] = ['Leistungsdatum', fmt_date($inv['delivery_date'])];
        }
        if (($inv['order_reference'] ?? '') !== '') {
            $meta[] = ['Unser Auftrag', $inv['order_reference']];
        }
        if (($inv['buyer_order_reference'] ?? '') !== '') {
            $meta[] = ['Ihre Bestellung', $inv['buyer_order_reference']];
        }
        if (!in_array($inv['buyer_reference'] ?? '', ['', $inv['order_reference'] ?? '', $inv['buyer_order_reference'] ?? ''], true)) {
            $meta[] = ['Ihre Referenz', $inv['buyer_reference']];
        }
        if (($b['vat_id'] ?? '') !== '') {
            $meta[] = ['Ihre USt-IdNr.', $b['vat_id']];
        }
        $my = 140;
        foreach ($meta as [$k, $v]) {
            $pdf->text(320, $my, $k, 'F1', 8.5, 'L', self::GREY);
            $pdf->text(self::R, $my, $v, 'F1', 8.5, 'R');
            $my += 12;
        }
        $y = max($y, $my) + 28;
        $pdf->text(self::L, $y, $title, 'F2', 15);
        $y += 22;
        if (($inv['note'] ?? '') !== '') {
            foreach ($pdf->wrap($inv['note'], 'F1', 9.5, self::R - self::L) as $line) {
                $pdf->text(self::L, $y, $line, 'F1', 9.5);
                $y += 13;
            }
            $y += 6;
        }

        // Positionen
        $cols = ['pos' => self::L, 'desc' => self::L + 26, 'qty' => 352, 'price' => 425, 'tax' => 462, 'total' => self::R];
        $header = function (float $y) use ($pdf, $cols): float {
            $pdf->rect(self::L - 4, $y - 11, self::R - self::L + 8, 16, [238, 241, 245]);
            $pdf->text($cols['pos'], $y, 'Pos.', 'F2', 8);
            $pdf->text($cols['desc'], $y, 'Leistung', 'F2', 8);
            $pdf->text($cols['qty'], $y, 'Menge', 'F2', 8, 'R');
            $pdf->text($cols['price'], $y, 'Einzelpreis', 'F2', 8, 'R');
            $pdf->text($cols['tax'], $y, 'USt', 'F2', 8, 'R');
            $pdf->text($cols['total'], $y, 'Betrag netto', 'F2', 8, 'R');
            return $y + 18;
        };
        $y = $header($y);
        foreach ($inv['lines'] as $i => $l) {
            $desc = $l['description'] . ((int)$l['discount_pct'] > 0 ? "\nabzüglich " . (int)$l['discount_pct'] . ' % Rabatt' : '');
            $lines = $pdf->wrap($desc, 'F1', 9, $cols['qty'] - 60 - $cols['desc']);
            if ($y + 12 * count($lines) > self::BOTTOM) {
                self::footer($pdf, $inv);
                $pdf->addPage();
                $y = $header(70);
            }
            $pdf->text($cols['pos'], $y, (string)($i + 1), 'F1', 9);
            $pdf->text($cols['qty'], $y, QuoteItems::qty((int)$l['quantity_milli']) . (($l['unit'] ?? '') !== '' ? ' ' . $l['unit'] : ''), 'F1', 9, 'R');
            $pdf->text($cols['price'], $y, $money((int)$l['unit_price_cents']), 'F1', 9, 'R');
            $pdf->text($cols['tax'], $y, (int)$l['tax_rate'] . ' %', 'F1', 9, 'R');
            $pdf->text($cols['total'], $y, $money((int)$l['total_cents']), 'F1', 9, 'R');
            foreach ($lines as $line) {
                $pdf->text($cols['desc'], $y, $line, 'F1', 9);
                $y += 12;
            }
            $y += 4;
        }
        // Summen
        $t = $inv['totals'];
        $basis = Cii::basisByRate($inv['lines']);
        $rows = [['Summe netto', $money($t['net']), 'F1']];
        foreach ($t['taxes'] as $rate => $tax) {
            $rows[] = [$rate > 0 ? "zzgl. $rate % Umsatzsteuer auf " . $money($basis[$rate] ?? 0) : '0 % Umsatzsteuer auf ' . $money($basis[$rate] ?? 0), $money((int)$tax), 'F1'];
        }
        $rows[] = [$isCredit ? 'Korrekturbetrag (zu Ihren Gunsten)' : 'Rechnungsbetrag', $money($t['gross']), 'F2'];
        if ($y + 16 * count($rows) + 90 > self::BOTTOM) {
            self::footer($pdf, $inv);
            $pdf->addPage();
            $y = 70;
        }
        $pdf->line(300, $y - 4, self::R, $y - 4, 0.5);
        $y += 10;
        foreach ($rows as [$k, $v, $f]) {
            $pdf->text(self::R - 110, $y, $k, $f, 9, 'R');
            $pdf->text(self::R, $y, $v, $f, 9, 'R');
            $y += 14;
        }
        $y += 12;
        $closing = [];
        if (($inv['legal_note'] ?? '') !== '') {
            $closing[] = $inv['legal_note'];
        }
        if (!$isCredit) {
            $pay = ($inv['payment_terms'] ?? '') !== '' ? $inv['payment_terms'] : 'Zahlbar bis ' . fmt_date($inv['due_date']) . ' ohne Abzug.';
            if (($s['iban'] ?? '') !== '') {
                $pay .= ' Bitte überweisen Sie den Betrag unter Angabe der Rechnungsnummer ' . $inv['number'] . ' auf das Konto IBAN ' . self::iban($s['iban'])
                    . (($s['bic'] ?? '') !== '' ? ', BIC ' . $s['bic'] : '') . (($s['bank_name'] ?? '') !== '' ? ' (' . $s['bank_name'] . ')' : '') . '.';
            }
            $closing[] = $pay;
        } else {
            $closing[] = 'Diese Rechnungskorrektur storniert die Rechnung ' . $inv['preceding']['number'] . ' vollständig. Bereits gezahlte Beträge erstatten wir.';
        }
        foreach ($closing as $para) {
            foreach ($pdf->wrap($para, 'F1', 9, self::R - self::L) as $line) {
                if ($y > self::BOTTOM) {
                    self::footer($pdf, $inv);
                    $pdf->addPage();
                    $y = 70;
                }
                $pdf->text(self::L, $y, $line, 'F1', 9);
                $y += 12;
            }
            $y += 6;
        }
        self::footer($pdf, $inv);

        if ($xml !== null) {
            [$schema, $props] = Cii::facturXXmp();
            $pdf->xmpSchema($schema);
            $pdf->attachXml('factur-x.xml', $xml, 'Alternative', 'Factur-X/ZUGFeRD invoice', $props);
        }
        return $pdf->output();
    }

    private static function footer(PdfA $pdf, array $inv): void
    {
        $s = $inv['seller'];
        $colW = (self::R - self::L) / 3;
        $blocks = [
            array_filter([$s['name'], $s['street'] ?? '', trim(($s['postcode'] ?? '') . ' ' . ($s['city'] ?? ''))]),
            array_filter([($s['phone'] ?? '') !== '' ? 'Tel. ' . $s['phone'] : '', $s['email'] ?? '',
                ($s['vat_id'] ?? '') !== '' ? 'USt-IdNr. ' . $s['vat_id'] : '', ($s['tax_number'] ?? '') !== '' ? 'Steuernr. ' . $s['tax_number'] : '']),
            array_filter([$s['bank_name'] ?? '', ($s['iban'] ?? '') !== '' ? 'IBAN ' . self::iban($s['iban']) : '', ($s['bic'] ?? '') !== '' ? 'BIC ' . $s['bic'] : '']),
        ];
        $pdf->line(self::L, 778, self::R, 778, 0.3, self::GREY);
        foreach ($blocks as $i => $lines) {
            $y = 790;
            foreach ($lines as $line) {
                $pdf->text(self::L + $i * $colW, $y, $line, 'F1', 7, 'L', self::GREY);
                $y += 9;
            }
        }
        if (($inv['footer'] ?? '') !== '') {
            $pdf->text(self::L, 830, str_replace("\n", ' · ', $inv['footer']), 'F1', 6.5, 'L', self::GREY);
        }
        $pdf->text(self::R, 830, 'Seite ' . $pdf->pageCount(), 'F1', 7, 'R', self::GREY);
    }

    public static function iban(string $iban): string
    {
        return trim(chunk_split(strtoupper(str_replace(' ', '', $iban)), 4, ' '));
    }
}
